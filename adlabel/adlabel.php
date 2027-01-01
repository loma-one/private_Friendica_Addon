<?php
/**
 * Name: adlabel
 * Description: User-side labeling of commercial posts ("advertisement") at the beginning of a post.
 * Version: 1.1
 * Author: Matthias Ebers <https://loma.ml/profile/feb>
 *
 * Copyright (C) 2027, Matthias Ebers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Friendica\Core\Hook;
use Friendica\Core\Renderer;
use Friendica\DI;

const AD_MARKER = "\u{200B}";

function adlabel_install()
{
	Hook::register('post_local', __FILE__, 'adlabel_post_hook');
	Hook::register('jot_networks', __FILE__, 'adlabel_jot_nets');
	Hook::register('addon_settings', __FILE__, 'adlabel_settings');
	Hook::register('addon_settings_post', __FILE__, 'adlabel_settings_post');
}

function adlabel_uninstall()
{
	Hook::unregister('post_local', __FILE__, 'adlabel_post_hook');
	Hook::unregister('jot_networks', __FILE__, 'adlabel_jot_nets');
	Hook::unregister('addon_settings', __FILE__, 'adlabel_settings');
	Hook::unregister('addon_settings_post', __FILE__, 'adlabel_settings_post');
}

function adlabel_jot_nets(array &$jotnets_fields)
{
	$uid = DI::userSession()->getLocalUserId();
	if (!$uid) {
		return;
	}

	if (DI::pConfig()->get($uid, 'adlabel', 'enabled')) {
		$jotnets_fields[] = [
			'type'  => 'checkbox',
			'field' => [
				'adlabel_mark',
				DI::l10n()->t('Advertisement ( commercial post )'),
				false
			]
		];
	}
}

function adlabel_post_hook(array &$b)
{
	if (empty($b['uid']) || !DI::pConfig()->get($b['uid'], 'adlabel', 'enabled', false)) {
		return;
	}

	if (empty($_REQUEST['adlabel_mark'])) {
		return;
	}

	$isComment = !empty($b['parent']) && ($b['parent'] != ($b['uri-id'] ?? null));
	if ($isComment || strpos($b['body'], AD_MARKER) !== false) {
		return;
	}

	$advertiser = trim(DI::pConfig()->get($b['uid'], 'adlabel', 'advertiser', ''));
	$link       = trim(DI::pConfig()->get($b['uid'], 'adlabel', 'link', ''));
	$prefix     = trim(DI::pConfig()->get($b['uid'], 'adlabel', 'prefix', DI::l10n()->t('Advertisement')));

	if ($advertiser !== '' && $link !== '') {
		$label = '[b]' . $prefix . ':[/b] [url=' . $link . ']' . $advertiser . '[/url]';
	} elseif ($advertiser !== '') {
		$label = '[b]' . $prefix . ':[/b] ' . $advertiser;
	} else {
		$label = '[b]' . $prefix . '[/b]';
	}

	if (!empty($b['body'])) {
		$b['body'] = AD_MARKER . $label . "\n\n[hr]\n" . ltrim($b['body']);
	}
}

function adlabel_settings(array &$data)
{
	$uid = DI::userSession()->getLocalUserId();
	if (!$uid) {
		return;
	}

	$enabled    = DI::pConfig()->get($uid, 'adlabel', 'enabled', false);
	$advertiser = DI::pConfig()->get($uid, 'adlabel', 'advertiser', '');
	$link       = DI::pConfig()->get($uid, 'adlabel', 'link', '');
	$prefix     = DI::pConfig()->get($uid, 'adlabel', 'prefix', DI::l10n()->t('Advertisement'));

	$preview = $prefix;
	if ($advertiser !== '') {
		$preview .= ': ' . $advertiser;
	}

	$t = Renderer::getMarkupTemplate('settings.tpl', 'addon/adlabel/');
	$html = Renderer::replaceMacros($t, [
		'$description' => DI::l10n()->t('Marks posts that you flag as advertising in the composer with a label at the beginning of the post.'),
		'$enabled'     => ['enabled', DI::l10n()->t('Enable this addon'), $enabled],
		'$prefix'      => ['prefix', DI::l10n()->t('Label text'), $prefix],
		'$advertiser'  => ['advertiser', DI::l10n()->t('Advertiser ( name or company )'), $advertiser],
		'$link_field'  => ['link', DI::l10n()->t('Link to the advertiser ( profile or website )'), $link],
		'$preview'     => $preview,
	]);

	$data = [
		'addon' => 'adlabel',
		'title' => DI::l10n()->t('Advertisement labeling'),
		'html'  => $html,
	];
}

function adlabel_settings_post(array &$b)
{
	$uid = DI::userSession()->getLocalUserId();
	if (!$uid || (empty($_POST['adlabel-submit']) && empty($_POST['adlabel-form']))) {
		return;
	}

	DI::pConfig()->set($uid, 'adlabel', 'enabled', !empty($_POST['enabled']));
	DI::pConfig()->set($uid, 'adlabel', 'prefix', trim($_POST['prefix'] ?? '') ?: DI::l10n()->t('Advertisement'));
	DI::pConfig()->set($uid, 'adlabel', 'advertiser', trim($_POST['advertiser'] ?? ''));
	DI::pConfig()->set($uid, 'adlabel', 'link', trim($_POST['link'] ?? ''));
}
