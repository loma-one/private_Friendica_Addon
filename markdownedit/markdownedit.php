<?php

/**
 * Name: Markdown Edit
 * Description: PoC. Keeps a Markdown copy of posts created with the Markdown addon, so they can be edited in Markdown again. Requires the Markdown addon.
 * Version: 0.1
 * Author: Matthias Ebers <https://loma.ml/profile/feb>
 *
 * Copyright (C) 2026
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Friendica\Core\Hook;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Util\DateTimeFormat;

function markdownedit_install()
{
	DBA::e("CREATE TABLE IF NOT EXISTS `markdownedit` (
		`uri-id`  int unsigned     NOT NULL,
		`body`    mediumtext      NOT NULL,
		`updated` datetime       NOT NULL DEFAULT current_timestamp(),
		PRIMARY KEY (`uri-id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

	Hook::register('post_local_start', __FILE__, 'markdownedit_post_local_start', 1);
	Hook::register('post_local_end', __FILE__, 'markdownedit_post_local_end');
	Hook::register('template_vars', __FILE__, 'markdownedit_template_vars');
	Hook::register('cron', __FILE__, 'markdownedit_cron');
}

function markdownedit_uninstall()
{
	Hook::unregister('post_local_start', __FILE__, 'markdownedit_post_local_start');
	Hook::unregister('post_local_end', __FILE__, 'markdownedit_post_local_end');
	Hook::unregister('template_vars', __FILE__, 'markdownedit_template_vars');
	Hook::unregister('cron', __FILE__, 'markdownedit_cron');

	DBA::e("DROP TABLE IF EXISTS `markdownedit`");
}

function markdownedit_post_local_start(&$request)
{
	$uid = DI::userSession()->getLocalUserId();

	if (empty($request['body']) || !$uid || !DI::pConfig()->get($uid, 'markdown', 'enabled')) {
		return;
	}

	if (!empty($request['post_id'])) {
		$item = Post::selectFirst(['uri-id'], [
			'id'        => $request['post_id'],
			'uid'       => $uid,
			'author-id' => Contact::getPublicIdByUserId($uid),
			'deleted'   => false,
		]);

		if (!empty($item['uri-id'])) {
			markdownedit_store($item['uri-id'], $request['body']);
		}
		return;
	}

	markdownedit_pending($request['body']);
}

function markdownedit_post_local_end(&$item)
{
	$body = markdownedit_pending();

	if ($body === '' || !DI::userSession()->getLocalUserId()) {
		return;
	}

	$uid    = DI::userSession()->getLocalUserId();
	$postId = is_array($item) ? (int)($item['id'] ?? $item['post_id'] ?? 0) : (int)$item;
	$post   = $postId
		? Post::selectFirst(['uri-id', 'uid', 'author-id', 'gravity'], ['id' => $postId])
		: Post::selectFirst(['uri-id', 'uid', 'author-id', 'gravity'], ['uri-id' => (int)($item['uri-id'] ?? 0)]);

	if (empty($post)
		|| (int)$post['uid'] !== $uid
		|| (int)$post['author-id'] !== (int)Contact::getPublicIdByUserId($uid)
		|| !in_array((int)$post['gravity'], [Item::GRAVITY_PARENT, Item::GRAVITY_COMMENT], true)) {
		return;
	}

	$uriId = (int)$post['uri-id'];

	markdownedit_pending('');
	markdownedit_store($uriId, $body);
}

function markdownedit_template_vars(&$data)
{
	if (!is_array($data) || !is_array($data['vars'] ?? null)) {
		return;
	}

	$vars = &$data['vars'];

	if (basename((string)($data['template'] ?? $data['name'] ?? '')) !== 'jot.tpl'
		|| empty($vars['$is_edit']) || empty($vars['$post_id'])) {
		return;
	}

	$uid = DI::userSession()->getLocalUserId();

	if (!$uid) {
		return;
	}

	$item = Post::selectFirst(['uri-id'], [
		'id'        => $vars['$post_id'],
		'uid'       => $uid,
		'author-id' => Contact::getPublicIdByUserId($uid),
		'deleted'   => false,
	]);

	if (empty($item['uri-id'])) {
		return;
	}

	$copy = DBA::selectFirst('markdownedit', ['body'], ['uri-id' => $item['uri-id']]);

	if (!empty($copy['body'])) {
		$vars['$content'] = $copy['body'];
	}
}

function markdownedit_cron(&$data = null)
{
	DBA::e("DELETE m FROM `markdownedit` m LEFT JOIN `item-uri` i ON m.`uri-id` = i.`id` WHERE i.`id` IS NULL");
}

function markdownedit_pending(string $body = ''): string
{
	static $pending = '';

	if (func_num_args() > 0) {
		$pending = $body;
	}

	return $pending;
}

function markdownedit_store(int $uriId, string $body)
{
	DBA::replace('markdownedit', [
		'uri-id'  => $uriId,
		'body'    => $body,
		'updated' => DateTimeFormat::utcNow(),
	]);
}
