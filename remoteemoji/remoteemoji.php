<?php
/**
 * Name: RemoteEmoji Hybrid
 * Description: Combines a local emoji package with the dynamic integration of custom emojis via the standard API (https://instanz.tld/api/v1/custom_emojis).
 * Version: 1.9.5
 * Author: Matthias Ebers
 */

use Friendica\Content\Smilies;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\Hook;
use Friendica\Core\Protocol;
use Friendica\DI;
use Friendica\Util\Proxy;

function remoteemoji_install()
{
	Hook::register('smilie', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_smilies');
	Hook::register('put_item_in_cache', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_put_item_in_cache');
	Hook::register('plugin_admin', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_addon_admin');
	Hook::register('plugin_admin_post', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_addon_admin_post');
}

function remoteemoji_uninstall()
{
	Hook::unregister('smilie', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_smilies');
	Hook::unregister('put_item_in_cache', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_put_item_in_cache');
	Hook::unregister('plugin_admin', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_addon_admin');
	Hook::unregister('plugin_admin_post', 'addon/remoteemoji/remoteemoji.php', 'remoteemoji_addon_admin_post');
}

function remoteemoji_get_local_pack(): array
{
	static $pack = null;
	static $mtime = 0;

	$jsonFile = __DIR__ . '/emoji_pack.json';

	if (!file_exists($jsonFile)) {
		return [];
	}

	$current = filemtime($jsonFile);
	if ($pack === null || $current !== $mtime) {
		$data = json_decode(file_get_contents($jsonFile), true);
		$pack = is_array($data) ? $data : [];
		$mtime = $current;
	}

	return $pack;
}

function remoteemoji_smilies(array &$b)
{
	$baseUrl = DI::baseUrl() . '/addon/remoteemoji/';

	foreach (remoteemoji_get_local_pack() as $emoji) {
		if (empty($emoji['shortname']) || empty($emoji['filepath'])) {
			continue;
		}

		$shortname = $emoji['shortname'];
		$display   = htmlspecialchars(trim($shortname, ':'), ENT_QUOTES, 'UTF-8');
		$imgUrl    = $baseUrl . htmlspecialchars($emoji['filepath'], ENT_QUOTES, 'UTF-8');

		$b['texts'][] = $shortname;
		$b['icons'][] = '<img class="smiley remoteemoji-local" '
			. 'style="display:inline-block;width:20px;height:20px;vertical-align:middle;object-fit:contain;border:0;margin-right:4px;" '
			. 'src="' . $imgUrl . '" alt="' . $display . '" title="' . $display . '" />';
	}
}

function remoteemoji_put_item_in_cache(array &$hook_data)
{
	if (empty($hook_data['item']['author-link'])) {
		return;
	}

	if (!in_array($hook_data['item']['network'] ?? '', [Protocol::OSTATUS, Protocol::ACTIVITYPUB, Protocol::DFRN])) {
		return;
	}

	$emojis = remoteemoji_get_remote_emojis_for_author($hook_data['item']['author-link']);
	if (empty($emojis)) {
		return;
	}

	$parts = preg_split('/(<[^>]+>)/', $hook_data['rendered-html'], -1, PREG_SPLIT_DELIM_CAPTURE);
	if ($parts === false) {
		return;
	}

	$textOnly = strip_tags($hook_data['rendered-html']);
	$used = [];
	foreach ($emojis as $shortcode => $url) {
		if (str_contains($textOnly, ':' . $shortcode . ':')) {
			$used[$shortcode] = $url;
		}
	}

	if (empty($used)) {
		return;
	}

	$uriId = (int)($hook_data['item']['uri-id'] ?? 0);

	$emojis = remoteemoji_build_smilies($used, $uriId);

	foreach ($parts as $key => $part) {
		if ($part === '' || $part[0] === '<') {
			continue;
		}
		$parts[$key] = Smilies::replaceFromArray($part, $emojis);
	}

	$hook_data['rendered-html'] = implode('', $parts);
}

function remoteemoji_build_smilies(array $emojiMap, int $uriId): array
{
	$smilies = ['texts' => [], 'icons' => []];

	foreach ($emojiMap as $shortcode => $url) {
		$display = htmlspecialchars($shortcode, ENT_QUOTES, 'UTF-8');

		$icon = '<img class="smiley remoteemoji-remote emoji" '
			. 'style="width:20px;height:20px;vertical-align:middle;object-fit:contain;border:0;" '
			. 'src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" '
			. 'alt="' . $display . '" title="' . $display . '" />';

		if ($uriId > 0 && !Proxy::isLocalImage($url)) {
			$icon = Proxy::proxifyHtml($icon, $uriId);
		}

		$smilies['texts'][] = ':' . $shortcode . ':';
		$smilies['icons'][] = $icon;
	}

	return $smilies;
}

function remoteemoji_get_remote_emojis_for_author(string $author_link): array
{
	$url_parts = parse_url($author_link);
	if (empty($url_parts['host']) || ($url_parts['scheme'] ?? '') !== 'https') {
		return [];
	}

	$apiBaseUrl = 'https://' . $url_parts['host'] . (isset($url_parts['port']) ? ':' . $url_parts['port'] : '');

	if (strcasecmp($url_parts['host'], parse_url((string)DI::baseUrl(), PHP_URL_HOST)) === 0) {
		return [];
	}

	$cacheKey = 'remoteemoji_v5:' . $apiBaseUrl;

	$emojis = DI::cache()->get($cacheKey);
	if (!empty($emojis) && !DI::config()->get('system', 'ignore_cache')) {
		return $emojis;
	}

	$emojis = remoteemoji_fetch_remote_emojis($apiBaseUrl);

	DI::cache()->set(
		$cacheKey,
		$emojis,
		empty($emojis) ? Duration::QUARTER_HOUR : Duration::HOUR
	);

	return $emojis;
}

function remoteemoji_fetch_remote_emojis(string $apiBaseUrl): array
{
	$emojis = [];

	try {
		$fetchResult = DI::httpClient()->get($apiBaseUrl . '/api/v1/custom_emojis');
	} catch (\Throwable $e) {
		return $emojis;
	}

	if (!$fetchResult->isSuccess()) {
		return $emojis;
	}

	$list = json_decode($fetchResult->getBodyString(), true);
	if (!is_array($list)) {
		return $emojis;
	}

	foreach ($list as $emoji) {
		if (empty($emoji['shortcode']) || empty($emoji['url'])) {
			continue;
		}

		$emojis[$emoji['shortcode']] = $emoji['static_url'] ?? $emoji['url'];
	}

	return $emojis;
}

function remoteemoji_generate_pack(): array
{
	$baseDir  = __DIR__ . '/icons';
	$jsonFile = __DIR__ . '/emoji_pack.json';

	if (!is_dir($baseDir)) {
		return ['error' => 'Der Ordner /icons existiert nicht. Bitte lege diesen im Addon-Verzeichnis an.'];
	}

	$allowedExtensions = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
	$emojiPack = [];
	$collisions = [];

	$directory = new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS);
	$iterator = new RecursiveIteratorIterator($directory);

	foreach ($iterator as $file) {
		if (!$file->isFile()) {
			continue;
		}

		$ext = strtolower($file->getExtension());
		if (!in_array($ext, $allowedExtensions)) {
			continue;
		}

		$relativePath = 'icons/' . ltrim(str_replace($baseDir, '', $file->getPathname()), '/\\');
		$relativePath = str_replace('\\', '/', $relativePath);

		$filenameKey = $file->getBasename('.' . $file->getExtension());
		$jsonKey = strtolower($filenameKey);

		if (isset($emojiPack[$jsonKey]) && $emojiPack[$jsonKey]['filepath'] !== $relativePath) {
			$collisions[] = $jsonKey;
		}

		$emojiPack[$jsonKey] = [
			'shortname' => ':' . $filenameKey . ':',
			'filepath'  => $relativePath,
		];
	}

	ksort($emojiPack);

	if (file_put_contents($jsonFile, json_encode($emojiPack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
		return ['error' => 'Datei emoji_pack.json konnte nicht geschrieben werden. Bitte Schreibrechte prüfen.'];
	}

	$message = count($emojiPack) . ' Emojis erfolgreich in die emoji_pack.json eingetragen.';
	if ($collisions) {
		$message .= ' Achtung, Namens-Kollisionen (nur die jeweils letzte Datei wurde übernommen): ' . implode(', ', array_unique($collisions));
	}

	return ['success' => $message];
}

function remoteemoji_addon_admin(&$o)
{
	$currentCount = count(remoteemoji_get_local_pack());

	$statusHtml = '';
	if (!empty($_SESSION['remoteemoji_status_success'])) {
		$statusHtml = '<div class="alert alert-success">' . htmlspecialchars($_SESSION['remoteemoji_status_success']) . '</div>';
		unset($_SESSION['remoteemoji_status_success']);
	} elseif (!empty($_SESSION['remoteemoji_status_error'])) {
		$statusHtml = '<div class="alert alert-danger">' . htmlspecialchars($_SESSION['remoteemoji_status_error']) . '</div>';
		unset($_SESSION['remoteemoji_status_error']);
	}

	$o = '
		<div class="addon-admin-page">
			<h3>RemoteEmoji Hybrid Einstellungen</h3>
			' . $statusHtml . '
			<p>Mit diesem Addon kannst du lokale Emojis verwalten und dynamisch mit Remote-Instanzen synchronisieren.</p>

			<div class="well">
				<p>Aktuell in der <code>emoji_pack.json</code> registrierte Emojis: <strong>' . $currentCount . '</strong></p>
				<p><strong>Anleitung:</strong> Lade neue Emoji-Dateien (.png, .jpg, .jpeg, .gif, .webp) per FTP/SSH in den Ordner <code>addon/remoteemoji/icons/</code> (Unterordner sind erlaubt). Klicke anschließend auf den Button unten, um die Index-Datei zu aktualisieren.</p>
				<p><strong>Remote-Emojis:</strong> Shortcodes wie <code>:name:</code> aus Fremdinstanzen werden automatisch mit den Emojis der Autoren-Instanz angezeigt. Diese sind flüchtig und werden nur im Cache gehalten. Die Bilder laufen über den Picture Proxy, die IP-Adressen der Leser bleiben verborgen.</p>
			</div>

			<form action="' . DI::baseUrl() . '/admin/addons/remoteemoji" method="post">
				<input type="submit" name="remoteemoji_rebuild" class="btn btn-primary" value="emoji_pack.json jetzt generieren / aktualisieren" />
			</form>
		</div>
	';
}

function remoteemoji_addon_admin_post()
{
	if (!empty($_POST['remoteemoji_rebuild'])) {
		$result = remoteemoji_generate_pack();
		if (isset($result['success'])) {
			$_SESSION['remoteemoji_status_success'] = $result['success'];
		} else {
			$_SESSION['remoteemoji_status_error'] = $result['error'];
		}
	}
}
