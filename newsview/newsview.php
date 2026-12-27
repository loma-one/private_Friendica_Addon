<?php
/**
 * Name: Newsview
 * Description: Newspaper-style front page based on the Friendica timeline, available as a separate view at /newsview.
 * Version: 0.1
 * Author: Matthias Ebers <https://loma.ml/profile/feb>
 *
 * Copyright (C) 2026
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Friendica\Content\Text\BBCode;
use Friendica\Core\Hook;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Post;
use Friendica\Model\Post\Media;
use Friendica\Model\User;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Util\DateTimeFormat;

function newsview_install()
{
	Hook::register('nav_info', __FILE__, 'newsview_nav_info');
	Hook::register('head', __FILE__, 'newsview_head');
}

function newsview_uninstall()
{
	Hook::unregister('nav_info', __FILE__, 'newsview_nav_info');
	Hook::unregister('head', __FILE__, 'newsview_head');
}

/** Normalizes a raw list (one handle per line) to lowercase user@server handles. */
function newsview_parse_handles(string $raw): array
{
	$handles = [];
	foreach (preg_split('/[\r\n,;]+/', $raw) as $handle) {
		$handle = strtolower(trim(ltrim(trim($handle), '@')));
		if ($handle !== '' && str_contains($handle, '@')) {
			$handles[$handle] = true;
		}
	}
	return array_keys($handles);
}

/** Marks the addon as a module: /newsview is routed to newsview_content(). */
function newsview_module() {}

function newsview_content()
{
	// Logged-in users always; external viewers only when the admin enabled public access.
	if (!DI::userSession()->getLocalUserId() && !(int)DI::config()->get('newsview', 'public', 0)) {
		throw new ForbiddenException(DI::l10n()->t('This page is only available to logged-in users.'));
	}

	$fields = ['uri-id', 'received', 'plink', 'author-name', 'author-link', 'author-avatar', 'body', 'rendered-html'];

	// uid = 0 = all public posts received by the node (selectThreadForUser doesn't filter by uid itself)
	$condition = ['uid' => 0];
	$params    = ['order' => ['received' => true], 'limit' => 61]; // 1 hero + 60 cards

	$handles = newsview_parse_handles((string)DI::config()->get('newsview', 'handles', ''));
	if (!empty($handles)) {
		// Allowlist active: handle match only, account-type check skipped (some news accounts
		// are unlabeled). Match addr/alias/profile URL — addr is not always set.
		$needles = [];
		foreach ($handles as $handle) {
			[$nick, $host] = explode('@', $handle, 2);
			$needles[] = $handle;
			$needles[] = 'https://' . $host . '/@' . $nick;
			$needles[] = 'https://' . $host . '/users/' . $nick;
			$needles[] = 'https://' . $host . '/profile/' . $nick;
		}
		$ph = implode(',', array_fill(0, count($needles), '?'));
		$condition = DBA::mergeConditions($condition, [
			"(`author-addr` IN ($ph) OR `author-alias` IN ($ph) OR `author-link` IN ($ph))",
			...$needles, ...$needles, ...$needles,
		]);
	} else {
		// No allowlist: only NEWS/ORGANISATION account types (AP actor Service/Organization)
		$condition['author-contact-type'] = [User::ACCOUNT_TYPE_NEWS, User::ACCOUNT_TYPE_ORGANISATION];
	}

	// Key by uri-id to remove duplicate rows (same as the core timeline does)
	$items = [];
	$result = Post::selectThreadForUser(0, $fields, $condition, $params);
	while ($row = DI::dba()->fetch($result)) {
		$items[$row['uri-id']] = $row;
	}
	DI::dba()->close($result);
	$items = array_values($items);

	// First image per post, one query for all items
	$images = [];
	$uriIds = array_column($items, 'uri-id');
	if (!empty($uriIds)) {
		$stmt = DI::dba()->select('post-media', ['uri-id', 'preview', 'url'], ['uri-id' => $uriIds, 'type' => Media::IMAGE], ['order' => ['id' => true]]);
		while ($media = DI::dba()->fetch($stmt)) {
			if (!isset($images[$media['uri-id']])) {
				$images[$media['uri-id']] = !empty($media['preview']) ? $media['preview'] : $media['url'];
			}
		}
		DI::dba()->close($stmt);
	}

	// Link previews: post-media type HTML (url, title, description, preview image)
	$previews = [];
	if (!empty($uriIds)) {
		$stmt = DI::dba()->select('post-media', ['uri-id', 'url', 'name', 'description', 'preview', 'publisher-name'], ['uri-id' => $uriIds, 'type' => Media::HTML], ['order' => ['id' => true]]);
		while ($link = DI::dba()->fetch($stmt)) {
			if (!isset($previews[$link['uri-id']])) {
				$previews[$link['uri-id']] = [
					'url'       => $link['url'],
					'title'     => !empty($link['name']) ? $link['name'] : $link['url'],
					'desc'      => trim($link['description'] ?? ''),
					'image'     => $link['preview'] ?? '',
					'publisher' => $link['publisher-name'] ?? '',
				];
			}
		}
		DI::dba()->close($stmt);
	}

	// Fallback: no preview card stored → first external URL from the raw body as minimal link box
	foreach ($items as $item) {
		if (!isset($previews[$item['uri-id']]) && preg_match('/https?:\/\/[^\s\]\)"\']+/i', $item['body'] ?? '', $m)) {
			$previews[$item['uri-id']] = ['url' => $m[0], 'title' => $m[0], 'desc' => '', 'image' => '', 'publisher' => ''];
		}
	}

	// Map DB keys to template-safe keys (Smarty parses "-" as minus operator)
	$cards = [];
	foreach ($items as $item) {
		$bodyHtml = trim($item['rendered-html'] ?? '');
		if ($bodyHtml === '' && !empty($item['body'])) {
			// rendered-html empty → render BBCode ourselves so links stay clickable
			$bodyHtml = BBCode::convertForUriId((int)$item['uri-id'], $item['body']);
		}
		// plain-text excerpt
		$text = trim(preg_replace('/\s+/', ' ', strip_tags($bodyHtml)));
		if ($text === '') {
			$text = trim(preg_replace('/\s+/', ' ', preg_replace('/\[[^\]]*\]/', ' ', $item['body'] ?? '')));
		}
		$cards[] = [
			'body_html'     => $bodyHtml,
			'excerpt'       => mb_substr($text, 0, 200),
			'plink'         => $item['plink'] ?? '',
			'when'          => DateTimeFormat::local($item['received'] ?? '', 'd.m.Y H:i'),
			'author_name'   => $item['author-name'] ?? '',
			'author_link'   => $item['author-link'] ?? '',
			'author_avatar' => $item['author-avatar'] ?? '',
			'image'         => $images[$item['uri-id']] ?? '',
			'link'          => $previews[$item['uri-id']] ?? null,
		];
	}

	$hero = array_shift($cards);
	if ($hero) {
		// The first message never shows an image
		$hero['image'] = '';
	}

	$tpl = Renderer::getMarkupTemplate('newsview.tpl', 'addon/newsview/');
	return Renderer::replaceMacros($tpl, [
		'$title' => DI::l10n()->t('News'),
		'$legal' => DI::l10n()->t('All contents and images on this page are subject to the rights of their respective rights holders. The respective users are responsible for the content.'),
		'$hero'  => $hero,
		'$items' => $cards,
	]);
}

/** Adds a "News" nav entry: [url, text, css class, title] */
function newsview_nav_info(&$b)
{
	// Shown to logged-in users, and to everyone when the admin enabled public access.
	$loggedIn = (bool)DI::userSession()->getLocalUserId();
	$public   = (bool)DI::config()->get('newsview', 'public', 0);
	if (!$loggedIn && !$public) {
		return;
	}

	$b['nav']['newsview'] = [
		'newsview',
		DI::l10n()->t('News'),
		DI::args()->getModuleName() === 'newsview' ? 'selected' : '',
		DI::l10n()->t('Newspaper-style view of the server-wide news stream'),
	];

	// Additional entry in the user menu (settings dropdown), only for logged-in users
	if ($loggedIn) {
		$b['nav']['usermenu'][] = [
			'newsview',
			DI::l10n()->t('News'),
			'',
			DI::l10n()->t('Open the news view'),
			newsview_menu_icon(),
		];
	}
}

/** Menu icon: Remixicon when available, FontAwesome fallback. */
function newsview_menu_icon(): string
{
	return is_dir(DI::basePath() . '/view/asset/remixicon') ? 'ri-newspaper-line' : 'fa-newspaper-o';
}

function newsview_head(&$b)
{
	if (DI::args()->getModuleName() === 'newsview') {
		DI::page()->registerStylesheet(__DIR__ . '/css/newsview.css');
	}
}

/** Admin settings on /admin/addons/newsview (auto-discovered via function_exists). */
function newsview_addon_admin(string &$o)
{
	$tpl = Renderer::getMarkupTemplate('admin.tpl', 'addon/newsview/');
	$o   = Renderer::replaceMacros($tpl, [
		'$submit'  => DI::l10n()->t('Save Settings'),
		'$public'  => ['newsview_public', DI::l10n()->t('Allow external (not logged-in) viewers to open /newsview (public news stream)'), (int)DI::config()->get('newsview', 'public', 0), ''],
		'$handles' => ['newsview_handles', DI::l10n()->t('Handles'), (string)DI::config()->get('newsview', 'handles', ''), DI::l10n()->t('One Fediverse handle per line, e.g. @ORF_News@orfodon.org. Only these accounts are shown in the news view; empty = no restriction.')],
	]);
}

function newsview_addon_admin_post()
{
	DI::config()->set('newsview', 'public', !empty($_POST['newsview_public']) ? 1 : 0);
	DI::config()->set('newsview', 'handles', implode("\n", newsview_parse_handles($_POST['newsview_handles'] ?? '')));
}
