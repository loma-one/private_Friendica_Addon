<?php

/**
 * Name: Custom CSS
 * Description: Create custom CSS themes for Friendica. SPA-compatible.
 * Version: 0.3
 * Author: Matthias Ebers <https://loma.ml/profile/feb>
 *
 * Copyright (C) 2026
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Friendica\Core\Hook;
use Friendica\DI;

function customcss_install(): void
{
	Hook::register('head', __FILE__, 'customcss_head');
	Hook::register('addon_settings', __FILE__, 'customcss_settings');
	Hook::register('addon_settings_post', __FILE__, 'customcss_settings_post');
}

function customcss_uninstall(): void
{
	Hook::unregister('head', __FILE__, 'customcss_head');
	Hook::unregister('addon_settings', __FILE__, 'customcss_settings');
	Hook::unregister('addon_settings_post', __FILE__, 'customcss_settings_post');
}

/**
 * Removes potentially dangerous constructs from user CSS:
 * - "</style" sequences (breakout of the <style> block)
 * - "@import" rules (loading remote stylesheets bypasses local control)
 * - "javascript:"/"vbscript:" URLs and legacy IE constructs (expression/behavior)
 * Regular styling, https:// and data: resources are not affected.
 */
function customcss_sanitize(string $css): string
{
	$css = (string) preg_replace('/<\/style/i', '', $css);
	$css = (string) preg_replace('/@import[^;]+;?/i', '', $css);
	$css = (string) preg_replace('/(?:javascript|vbscript)\s*:/i', '', $css);
	$css = (string) preg_replace('/(?:expression|behavior)\s*\(/i', '(', $css);
	return trim($css);
}

/**
 * URL of the help page shipped with the addon, or null if it is missing.
 */
function customcss_help_url(): ?string
{
	if (!is_file(__DIR__ . '/customcss-help.html')) {
		return null;
	}

	return DI::baseUrl() . '/addon/customcss/customcss-help.html';
}

/**
 * "head" hook: append a <style> block with admin and/or user CSS.
 *
 * @param string $html Head HTML (by reference)
 */
function customcss_head(string &$html): void
{
	$adminCss = customcss_sanitize((string) DI::config()->get('customcss', 'css', ''));
	$uid      = DI::userSession()->getLocalUserId();
	$userCss  = $uid ? customcss_sanitize((string) DI::pConfig()->get($uid, 'customcss', 'css', '')) : '';
	$enabled  = $uid ? (bool) DI::pConfig()->get($uid, 'customcss', 'enabled', true) : false;

	$html .= "\n<!-- customcss v1.6 active | adminCss:" . strlen($adminCss)
		. " | uid:" . (int) $uid
		. " | userCss:" . strlen($userCss)
		. " | userEnabled:" . ($enabled ? '1' : '0') . " -->\n";

	DI::logger()->debug('customcss: head hook', [
		'admin_css_len' => strlen($adminCss),
		'uid'           => $uid,
		'user_css_len'  => strlen($userCss),
		'user_enabled'  => $enabled,
	]);

	$css = '';
	if ($adminCss !== '') {
		$css .= "/* customcss: admin */\n" . $adminCss . "\n";
	}

	if ($uid && $enabled && $userCss !== '') {
		$css .= "/* customcss: user */\n" . $userCss . "\n";
	}

	if ($css !== '') {
		$html .= "\n<style>\n" . $css . "</style>\n";
	}
}

/**
 * Admin settings form (admin/addons/customcss).
 *
 * @param string $o Form HTML (by reference)
 */
function customcss_addon_admin(string &$o): void
{
	$css = htmlspecialchars((string) DI::config()->get('customcss', 'css', ''), ENT_COMPAT, 'UTF-8');

	$o = '<h3>' . DI::l10n()->t('Custom CSS') . '</h3>
	<p>' . DI::l10n()->t('This CSS is injected as a &lt;style&gt; block into the head of every page for all visitors. Changes apply immediately.') . '</p>
	<textarea name="customcss_admin_css" rows="12" class="form-control" style="font-family:monospace" spellcheck="false">' . $css . '</textarea>
	<div class="submit"><button type="submit" class="btn btn-primary" name="customcss_admin_submit" value="1">' . DI::l10n()->t('Save CSS') . '</button></div>';

	$helpUrl = customcss_help_url();
	if ($helpUrl) {
		$o .= '<p><a href="' . htmlspecialchars($helpUrl, ENT_COMPAT, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">' . DI::l10n()->t('Open the user help page (opens in a new tab)') . '</a></p>';
	}
}

/**
 * Admin settings form POST handler.
 */
function customcss_addon_admin_post(): void
{
	if (empty($_POST['customcss_admin_submit'])) {
		return;
	}

	DI::config()->set('customcss', 'css', customcss_sanitize($_POST['customcss_admin_css'] ?? ''));
	DI::sysmsg()->addInfo(DI::l10n()->t('Custom CSS saved.'));
}

/**
 * "addon_settings" hook: per-user settings form.
 *
 * @param array $data Settings data (by reference)
 */
function customcss_settings(array &$data): void
{
	$uid = DI::userSession()->getLocalUserId();
	if (!$uid) {
		return;
	}

	$enabled = (bool) DI::pConfig()->get($uid, 'customcss', 'enabled', true);
	$css = htmlspecialchars((string) DI::pConfig()->get($uid, 'customcss', 'css', ''), ENT_COMPAT, 'UTF-8');

	$html = '<div class="panel-body">
	<div class="form-checkbox">
		<label>
			<input type="checkbox" name="customcss_enabled" value="1"' . ($enabled ? ' checked' : '') . '>
			' . DI::l10n()->t('Enable my custom CSS') . '
		</label>
	</div>
	<p>' . DI::l10n()->t('This CSS is applied only to your own account. Other users and visitors are not affected. Changes apply immediately.') . '</p>
	<textarea name="customcss_user_css" rows="8" class="form-control" style="font-family:monospace" spellcheck="false">' . $css . '</textarea>';

	$helpUrl = customcss_help_url();
	if ($helpUrl) {
		$html .= '<p><a href="' . htmlspecialchars($helpUrl, ENT_COMPAT, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">' . DI::l10n()->t('Help: how to create your own CSS (opens in a new tab)') . '</a></p>';
	}

	$html .= '</div>';

	$data = [
		'addon' => 'customcss',
		'title' => DI::l10n()->t('Custom CSS'),
		'html'  => $html,
	];
}

/**
 * "addon_settings_post" hook: save per-user settings.
 *
 * @param array $data Settings POST data (by reference)
 */
function customcss_settings_post(array &$data): void
{
	$uid = DI::userSession()->getLocalUserId();
	if (!$uid || empty($_POST['customcss-submit'])) {
		return;
	}

	DI::pConfig()->set($uid, 'customcss', 'enabled', !empty($_POST['customcss_enabled']));
	DI::pConfig()->set($uid, 'customcss', 'css', customcss_sanitize($_POST['customcss_user_css'] ?? ''));
}
