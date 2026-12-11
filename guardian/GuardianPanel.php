<?php
/**
 * Name: Guardian
 * Description: Moderations-Panel mit Spam-Analyse, IP/ASN-Tracking, Wellen-Erkennung, Panel-Aktionen und optionalem Auto-Block.
 * Version: 0.10.0
 * Author: Matthias Ebers <https://loma.ml/profile/feb>
 *
 */

use Friendica\Core\Hook;
use Friendica\Core\System;
use Friendica\DI;
use Friendica\Model\User;

define('GUARDIAN_CLUSTER_WINDOW', 48 * 3600);
define('GUARDIAN_DECISION_TTL', 90 * 86400);

function guardian_default_dc_asns(): array
{
	return [
		14061,  // DigitalOcean
		16276,  // OVH
		24940,  // Hetzner
		20473,  // Choopa / Vultr
		9009,   // M247
		16509,  // Amazon AWS
		396982, // Google Cloud
		8075,   // Microsoft Azure
		45102,  // Alibaba Cloud
		132203, // Tencent Cloud
		63949,  // Linode / Akamai
		51167,  // Contabo
		57523,  // Contabo
		208374, // netcup
		55286,  // B2 Net Solutions (Server-Hoster)
	];
}

function guardian_install()
{
	Hook::register('register_post', 'addon/guardian/guardian.php', 'guardian_register_post');
	Hook::register('register_account', 'addon/guardian/guardian.php', 'guardian_register_account');
	Hook::register('moderation_users_tabs', 'addon/guardian/guardian.php', 'guardian_users_tabs');
	Hook::register('moderation_mod_init', 'addon/guardian/guardian.php', 'guardian_moderation_mod_init');
	Hook::register('cron', 'addon/guardian/guardian.php', 'guardian_cron');
}

function guardian_uninstall()
{
	Hook::unregister('register_post', 'addon/guardian/guardian.php', 'guardian_register_post');
	Hook::unregister('register_account', 'addon/guardian/guardian.php', 'guardian_register_account');
	Hook::unregister('moderation_users_tabs', 'addon/guardian/guardian.php', 'guardian_users_tabs');
	Hook::unregister('moderation_mod_init', 'addon/guardian/guardian.php', 'guardian_moderation_mod_init');
	Hook::unregister('cron', 'addon/guardian/guardian.php', 'guardian_cron');
}

function guardian_client_ip(): string
{
	static $ip = null;

	if ($ip === null) {
		$ip = empty($_SERVER['REMOTE_ADDR'])
			? 'unknown'
			: (new \Friendica\App\Request(DI::config(), $_SERVER))->getRemoteAddress();
	}

	return $ip;
}

function guardian_check_dnsbl(string $ip): bool
{
	if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
		return false; // IPv6 wird nicht geprueft -> bewusst "nicht gelistet"
	}

	$ttl        = 7 * 86400;
	$cachedData = DI::config()->get('guardian_dnsbl', $ip);

	if (!is_null($cachedData)) {
		$cache = json_decode((string)$cachedData, true);
		if (is_array($cache) && isset($cache['time'], $cache['listed']) && ($cache['time'] + $ttl) > time()) {
			return (bool)$cache['listed'];
		}
	}

	$listed    = false;
	$reverseIp = implode('.', array_reverse(explode('.', $ip)));
	$lists     = [
		'zen.spamhaus.org',
		'bl.spamcop.net',
	];

	foreach ($lists as $list) {
		$result = gethostbyname($reverseIp . '.' . $list);

		if (!filter_var($result, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			continue; // NXDOMAIN: nicht gelistet
		}

		$long = ip2long($result);
		if ($long !== false && $long >= ip2long('127.0.0.0') && $long < ip2long('127.255.255.0')) {
			$listed = true;
			break;
		}
	}

	DI::config()->set('guardian_dnsbl', $ip, json_encode([
		'listed' => $listed,
		'time'   => time(),
	]));

	return $listed;
}

function guardian_resolve_asn(string $ip): array
{
	$unknown = ['asn' => 0, 'holder' => 'Unbekannt'];

	if (!filter_var($ip, FILTER_VALIDATE_IP)) {
		return $unknown;
	}

	$ttl        = 7 * 86400;
	$cachedData = DI::config()->get('guardian_asn', $ip);

	if (!is_null($cachedData)) {
		$cache = json_decode((string)$cachedData, true);
		if (is_array($cache) && isset($cache['time']) && ($cache['time'] + $ttl) > time()) {
			return [
				'asn'    => (int)($cache['asn'] ?? 0),
				'holder' => (string)($cache['holder'] ?? 'Unbekannt'),
			];
		}
	}

	$result = $unknown;

	if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
		$query = implode('.', array_reverse(explode('.', $ip))) . '.origin.asn.cymru.com';
	} else {
		$hex   = bin2hex((string)inet_pton($ip));
		$query = implode('.', str_split(strrev($hex))) . '.origin6.asn.cymru.com';
	}

	$records = @dns_get_record($query, DNS_TXT);

	if (is_array($records) && !empty($records[0]['txt'])) {
		$parts = array_map('trim', explode('|', $records[0]['txt']));
		if (count($parts) >= 3 && (int)$parts[0] > 0) {
			$asn = (int)$parts[0];
			$holder = 'Land: ' . $parts[2];

			$fp = @fsockopen('whois.cymru.com', 43, $errno, $errstr, 5);
			if ($fp) {
				stream_set_timeout($fp, 5);
				fwrite($fp, " -v AS" . $asn . "\n");
				$response = '';
				while (!feof($fp)) {
					$response .= fread($fp, 1024);
				}
				fclose($fp);

				foreach (explode("\n", trim($response)) as $line) {
					$lineParts = array_map('trim', explode('|', $line));
					if (count($lineParts) >= 5 && (int)$lineParts[0] === $asn && stripos($line, 'AS Name') === false) {
						$holder = $lineParts[4];
						break;
					}
				}
			}

			$result = [
				'asn'    => $asn,
				'holder' => $holder,
			];
		}
	}

	DI::config()->set('guardian_asn', $ip, json_encode([
		'asn'    => $result['asn'],
		'holder' => $result['holder'],
		'time'   => time(),
	]));

	return $result;
}

function guardian_dc_asns(): array
{
	$configured = (string) DI::config()->get('guardian', 'dc_asns', '');
	$asns = array_map('intval', array_filter(array_map('trim', explode(',', $configured))));

	return ($asns === [0] || empty($asns)) ? guardian_default_dc_asns() : $asns;
}

function guardian_ip_entries(): array
{
	$stored = DI::config()->get('guardian_ips');
	$entries = [];

	if (is_array($stored)) {
		foreach ($stored as $nickname => $json) {
			$data = json_decode((string)$json, true);
			if (is_array($data) && isset($data['ip'], $data['time'])) {
				$entries[(string)$nickname] = $data;
			}
		}
	}

	return $entries;
}

function guardian_ip_counts(): array
{
	$counts = [];
	$limit  = time() - GUARDIAN_CLUSTER_WINDOW;

	foreach (guardian_ip_entries() as $entry) {
		if ($entry['time'] >= $limit) {
			$ip = (string)$entry['ip'];
			$counts[$ip] = ($counts[$ip] ?? 0) + 1;
		}
	}

	return $counts;
}

function guardian_asn_counts(array $ipCounts): array
{
	$counts = [];

	foreach (array_keys($ipCounts) as $ip) {
		$asn = guardian_resolve_asn($ip)['asn'];
		if ($asn > 0) {
			$counts[$asn] = ($counts[$asn] ?? 0) + $ipCounts[$ip];
		}
	}

	return $counts;
}

function guardian_score_nickname(string $nickname): array
{
	$score   = 0;
	$reasons = [];

	if (preg_match('/[0-9]{4,}/', $nickname, $m)) {
		$score += 30;
		$reasons[] = "Zahlen: " . $m[0];
	}

	if (preg_match('/[bcdfghjklmnpqrstvwxyz]{4,}/i', $nickname)) {
		$score += 40;
		$reasons[] = "Struktur: Konsonantenkette";
	}

	$lower  = strtolower(trim($nickname));
	$length = strlen($lower);
	if ($length >= 6) {
		$unique = count(array_unique(str_split($lower)));
		if ($length >= 12 && ($unique / $length) >= 0.8) {
			$score += 40;
			$reasons[] = "Zufalls-Check: Hoher Anteil unterschiedlicher Zeichen im Nickname";
		}
	}

	return ['score' => $score, 'reasons' => $reasons];
}

function guardian_score_email(string $email): array
{
	$score   = 0;
	$reasons = [];
	$email_lc = strtolower(trim($email));
	$domain = explode('@', $email_lc)[1] ?? '';

	$disallowed_raw = DI::config()->get('system', 'disallowed_email');
	$disallowed_array = preg_split('/[\s,]+/', (string)$disallowed_raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

	foreach ($disallowed_array as $pattern) {
		if ($email_lc === strtolower(trim($pattern)) || $domain === strtolower(trim($pattern))) {
			$score += 100;
			$reasons[] = "Blockliste: " . $pattern;
			break;
		}
	}

	if (preg_match('/\.(top|xyz|bid|buzz|monster|pw|tk|gq|cf|ga|ml|work|date|faith|win|loan|stream|racing|accountant|review)$/i', $email_lc, $m)) {
		$score += 60;
		$reasons[] = "TLD: ." . $m[1];
	}

	return ['score' => $score, 'reasons' => $reasons];
}

function guardian_score_registration(string $nickname, string $email, string $ip): array
{
	$score   = 0;
	$reasons = [];

	$nickScore = guardian_score_nickname($nickname);
	$score += $nickScore['score'];
	$reasons = array_merge($reasons, $nickScore['reasons']);

	$emailScore = guardian_score_email($email);
	$score += $emailScore['score'];
	$reasons = array_merge($reasons, $emailScore['reasons']);

	if ($ip !== 'unknown' && guardian_check_dnsbl($ip)) {
		$score += 80;
		$reasons[] = "DNSBL: IP auf Blacklist gelistet";
	}

	$asn = ($ip !== 'unknown') ? guardian_resolve_asn($ip)['asn'] : 0;
	if ($asn > 0 && in_array($asn, guardian_dc_asns(), true)) {
		$score += 40;
		$reasons[] = "Rechenzentrums-ASN: AS" . $asn;
	}

	$prior = 0;
	$limit = time() - GUARDIAN_CLUSTER_WINDOW;
	foreach (guardian_ip_entries() as $entry) {
		if ((string)$entry['ip'] === $ip && $entry['time'] >= $limit) {
			$prior++;
		}
	}
	if ($prior >= 2) {
		$clusterPoints = min(80, $prior * 40);
		$score += $clusterPoints;
		$reasons[] = "IP-Cluster: " . $prior . " Registrierungen von dieser IP (48 h)";
	}

	return ['score' => $score, 'reasons' => $reasons];
}

function guardian_record_decision(string $nickname, string $action, string $origin, int $score = 0, int $uid = 0): void
{
	DI::config()->set('guardian_decisions', $nickname, json_encode([
		'action' => $action,
		'origin' => $origin,
		'score'  => $score,
		'uid'    => $uid,
		'time'   => time(),
	]));
}

function guardian_gc(): void
{
	$expire7 = time() - (7 * 86400);
	$expire90 = time() - GUARDIAN_DECISION_TTL;

	foreach (['guardian_ips', 'guardian_dnsbl', 'guardian_asn'] as $namespace) {
		$stored = DI::config()->get($namespace);
		if (!is_array($stored)) {
			continue;
		}
		foreach ($stored as $key => $json) {
			$data = json_decode((string)$json, true);
			if (!is_array($data) || !isset($data['time']) || $data['time'] < $expire7) {
				DI::config()->delete($namespace, $key);
			}
		}
	}

	$decisions = DI::config()->get('guardian_decisions');
	if (is_array($decisions)) {
		foreach ($decisions as $key => $json) {
			$data = json_decode((string)$json, true);
			if (!is_array($data) || !isset($data['time']) || $data['time'] < $expire90) {
				DI::config()->delete('guardian_decisions', $key);
			}
		}
	}
}

function guardian_cron(&$b)
{
	guardian_gc();
}

function guardian_register_post(&$b)
{
	$ip       = guardian_client_ip();
	$nickname = trim((string) ($_POST['nickname'] ?? ''));
	$email    = trim((string) ($_POST['email'] ?? ''));

	if ($nickname === '') {
		return;
	}

	$score = guardian_score_registration($nickname, $email, $ip);

	DI::config()->set('guardian_ips', $nickname, json_encode([
		'ip'      => $ip,
		'time'    => time(),
		'score'   => $score['score'],
		'reasons' => $score['reasons'],
	]));
}

function guardian_register_account(&$b)
{
	$uid = (int)($b['uid'] ?? ($b['user']['uid'] ?? 0));
	if ($uid <= 0) {
		return;
	}

	$user = User::getById($uid, ['nickname']);
	if (empty($user['nickname'])) {
		return;
	}
	$nickname = (string)$user['nickname'];

	$entries = guardian_ip_entries();
	if (!isset($entries[$nickname])) {
		return;
	}

	$regScore = (int)($entries[$nickname]['score'] ?? 0);

	if (DI::config()->get('guardian', 'autoblock', false)
		&& $regScore >= (int) DI::config()->get('guardian', 'autoblock_threshold', 250)) {
		User::block($uid);
		guardian_record_decision($nickname, 'auto_blocked', 'registrierung', $regScore, $uid);
		DI::logger()->notice('Guardian: Auto-Block', ['uid' => $uid, 'nickname' => $nickname, 'score' => $regScore]);
	} else {
		guardian_record_decision($nickname, 'registered', 'registrierung', $regScore, $uid);
	}
}

function guardian_moderation_mod_init()
{
	if (!DI::userSession()->isSiteAdmin()) {
		return;
	}

	$t = \Friendica\Core\Renderer::getMarkupTemplate('guardian_nav.tpl', 'addon/guardian/');

	DI::page()['aside'] .= \Friendica\Core\Renderer::replaceMacros($t, [
		'$url' => DI::baseUrl() . '/guardian',
		'$header' => 'Guardian',
		'$label' => DI::l10n()->t('Guardian Audit'),
	]);
}

function guardian_users_tabs(array &$arr)
{
	if (!DI::userSession()->isSiteAdmin()) {
		return;
	}

	if (!isset($arr['tabs'])) {
		$arr['tabs'] = [];
	}

	$arr['tabs'][] = [
		'label' => 'Guardian Audit',
		'url'   => 'guardian',
		'sel'   => (DI::args()->getCommand() === 'guardian' ? 'active' : ''),
		'title' => 'Spam-Analyse',
		'id'    => 'admin-users-guardian',
	];
}

function guardian_module()
{
	if (!DI::userSession()->getLocalUserId() || !DI::userSession()->isSiteAdmin()) {
		System::externalRedirect(DI::baseUrl() . '/login');
	}
}

function guardian_post()
{
	if (!DI::userSession()->getLocalUserId() || !DI::userSession()->isSiteAdmin()) {
		System::externalRedirect(DI::baseUrl() . '/login');
	}

	$action = (string)($_POST['guardian_action'] ?? '');
	$uids   = array_filter(array_map('intval', (array)($_POST['guardian_uids'] ?? [])));

	if (!in_array($action, ['block', 'unblock', 'delete'], true) || empty($uids)) {
		System::externalRedirect(DI::baseUrl() . '/guardian');
	}

	if ($action === 'delete' && strtoupper(trim((string)($_POST['guardian_confirm'] ?? ''))) !== 'LOESCHEN') {
		DI::sysmsg()->addNotice('Löschen benötigt das Bestätigungswort LOESCHEN im Feld neben dem Button.');
		System::externalRedirect(DI::baseUrl() . '/guardian');
	}

	$done = 0;
	foreach ($uids as $uid) {
		$user = User::getById($uid, ['nickname']);
		if (empty($user['nickname'])) {
			continue;
		}

		switch ($action) {
			case 'block':
				User::block($uid);
				break;
			case 'unblock':
				User::block($uid, false);
				break;
			case 'delete':
				User::remove($uid);
				break;
		}

		guardian_record_decision((string)$user['nickname'], $action, 'panel');
		$done++;
	}

	DI::logger()->info('Guardian: Panel-Bulk-Aktion', ['action' => $action, 'count' => $done]);
	DI::sysmsg()->addNotice('Guardian: ' . $done . ' Account(s) bearbeitet (' . $action . ').');

	System::externalRedirect(DI::baseUrl() . '/guardian');
}

function guardian_content()
{
	if (!DI::userSession()->getLocalUserId() || !DI::userSession()->isSiteAdmin()) {
		System::externalRedirect(DI::baseUrl() . '/login');
	}

	$classFile = __DIR__ . '/GuardianPanel.php';
	if (file_exists($classFile)) {
		require_once($classFile);
	}

	$className = '\Friendica\Addon\guardian\GuardianPanel';

	try {
		if (class_exists($className)) {
			$panel = new $className();
			return $panel->getAuditContent();
		}
		return "Guardian konnte nicht geladen werden: Klasse nicht gefunden.";
	} catch (\Exception $e) {
		return "Guardian konnte nicht geladen werden. Fehler: " . $e->getMessage();
	}
}
