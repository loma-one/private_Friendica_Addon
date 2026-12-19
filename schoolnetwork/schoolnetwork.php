<?php
/**
 * Name: School Network
 * Description: Closed network mode for e.g. schools, universities, clubs and NGOs. Bundles and administers the relevant core configuration.
 * Version: 1.4
 * Author: Matthias Ebers <https://loma.ml/profile/feb>
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use Friendica\Core\Hook;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Module\BaseAdmin;
use Friendica\Module\Register;

function schoolnetwork_install()
{
    Hook::register('cron', __FILE__, 'schoolnetwork_cron');
}

function schoolnetwork_uninstall()
{
    Hook::unregister('cron', __FILE__, 'schoolnetwork_cron');
}

function schoolnetwork_apply(bool $enable): void
{
    $tx = DI::config()->beginTransaction();

    $tx->set('schoolnetwork', 'enabled', $enable);
    $tx->set('system', 'block_public', $enable);
    $tx->set('system', 'block_local_dir', $enable);
    $tx->set('system', 'local_search', $enable);
    $tx->set('system', 'display_local_media', !$enable);
    $tx->set('system', 'newuser_private', $enable);
    $tx->set('system', 'invitation_only', $enable);
    $tx->set('system', 'directory', $enable ? '' : 'https://dir.friendica.social');
    $tx->set('system', 'relay_scope', $enable ? '' : 'all');
    $tx->set('system', 'allowed_sites', $enable ? DI::baseUrl()->getHost() : '');
    $tx->set('config', 'register_policy', $enable ? Register::APPROVE : Register::OPEN);

    $tx->commit();

    DI::logger()->notice('schoolnetwork: closed network mode ' . ($enable ? 'enabled' : 'disabled'));
}

function schoolnetwork_cron(&$b)
{
    if (!DI::config()->get('schoolnetwork', 'enabled')) {
        return;
    }

    if (!DI::config()->get('schoolnetwork', 'cron_guard')) {
        return;
    }

    $fixed   = [];
    $changes = [];

    $host = DI::baseUrl()->getHost();
    if (DI::config()->get('system', 'allowed_sites') != $host) {
        $changes[] = ['system', 'allowed_sites', $host];
        $fixed[] = 'system.allowed_sites';
    }

    $enforce = DI::config()->get('schoolnetwork', 'enforce');
    if (is_array($enforce)) {
        foreach ($enforce as $rule) {
            if (!is_string($rule) || !str_contains($rule, '=') || !str_contains($rule, '.')) {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $rule, 2), 2, null);
            if (empty($key) || $value === null) {
                continue;
            }

            [$section, $name] = array_pad(explode('.', $key, 2), 2, null);
            if (empty($section) || empty($name)) {
                continue;
            }

            if (DI::config()->get($section, $name) !== ($value === '1')) {
                $changes[] = [$section, $name, $value === '1'];
                $fixed[] = $key;
            }
        }
    }

    if (!empty($changes)) {
        $tx = DI::config()->beginTransaction();
        foreach ($changes as [$section, $name, $value]) {
            $tx->set($section, $name, $value);
        }
        $tx->commit();

        DI::logger()->notice('schoolnetwork: cron guard re-applied settings', ['fixed' => $fixed]);
    }

    if (empty($fixed) || !DI::config()->get('schoolnetwork', 'notify_admin')) {
        return;
    }

    $last = (int) DI::config()->get('schoolnetwork', 'last_guard_mail');
    if ((time() - $last) < 3600) {
        return;
    }
    DI::config()->set('schoolnetwork', 'last_guard_mail', time());

    $admin = DI::config()->get('config', 'admin_email');
    if (empty($admin)) {
        return;
    }

    $mail = DI::emailer()
        ->newSystemMail()
        ->withMessage(
            DI::l10n()->t('Closed network guard'),
            DI::l10n()->t('The following settings were re-applied by the schoolnetwork cron guard:') . "\n"
                . implode("\n", $fixed)
        )
        ->withRecipient($admin)
        ->build();
    DI::emailer()->send($mail);
}

function schoolnetwork_addon_admin(&$o)
{
    $config = DI::config();

    $t = Renderer::getMarkupTemplate('admin.tpl', 'addon/schoolnetwork');
    $o .= Renderer::replaceMacros($t, [
        '$status_title'        => DI::l10n()->t('Current state of this node'),
        '$mode_closed'         => (bool) $config->get('schoolnetwork', 'enabled'),
        '$mode_label'          => $config->get('schoolnetwork', 'enabled') ? DI::l10n()->t('closed') : DI::l10n()->t('open'),
        '$mode_text'           => DI::l10n()->t('Closed network mode'),
        '$federation_closed'   => ($config->get('system', 'directory') == ''),
        '$federation_label'    => ($config->get('system', 'directory') == '') ? DI::l10n()->t('off') : DI::l10n()->t('active'),
        '$federation_text'     => DI::l10n()->t('Submission to the global directory'),

        '$registration_closed' => $config->get('config', 'register_policy') != Register::OPEN,
        '$registration_label'  => match ((int) $config->get('config', 'register_policy')) {
            Register::CLOSED  => DI::l10n()->t('closed'),
            Register::APPROVE => DI::l10n()->t('approval'),
            default           => DI::l10n()->t('open'),
        },
        '$registration_text'   => DI::l10n()->t('Registration policy'),

        '$federation_sites_closed' => (trim((string) $config->get('system', 'allowed_sites')) === DI::baseUrl()->getHost()),
        '$federation_sites_label'  => (trim((string) $config->get('system', 'allowed_sites')) === DI::baseUrl()->getHost())
            ? DI::l10n()->t('own server only') : DI::l10n()->t('open'),
        '$federation_sites_text'   => DI::l10n()->t('Federation: %s',
            DI::baseUrl()->getHost() . ' (' . (($config->get('system', 'allowed_sites') == '')
                ? DI::l10n()->t('no restriction')
                : $config->get('system', 'allowed_sites')) . ')'),

        '$enable_closed' => [
            'enable_closed',
            DI::l10n()->t('Enable closed network mode'),
            (bool) $config->get('schoolnetwork', 'enabled'),
            DI::l10n()->t('Blocks public access to profiles, posts, community pages, search and the directory for visitors who are not logged in. Login and password reset always remain available.'),
        ],
        '$force_cron_guard' => [
            'force_cron_guard',
            DI::l10n()->t('Cron guard'),
            $config->get('schoolnetwork', 'cron_guard'),
            DI::l10n()->t('Check and re-apply the enforced settings periodically. Only active when the closed network mode is enabled.'),
        ],
        '$notify_admin' => [
            'notify_admin',
            DI::l10n()->t('Notify admin'),
            $config->get('schoolnetwork', 'notify_admin'),
            DI::l10n()->t('Send a mail when the cron guard had to re-apply settings, at most one mail per hour.'),
        ],
        '$allowed_email' => [
            'allowed_email',
            DI::l10n()->t('Allowed email domains'),
            $config->get('system', 'allowed_email'),
            DI::l10n()->t('Comma separated list of email domains that are allowed to register, wildcards supported. Leave empty to allow any.'),
        ],
        '$max_registered_users' => [
            'max_registered_users',
            DI::l10n()->t('Maximum registered users'),
            $config->get('config', 'max_registered_users'),
            DI::l10n()->t('Maximum number of user accounts, 0 is unlimited. Same setting as in Admin → Site.'),
        ],

        '$submit'               => DI::l10n()->t('Save settings'),
        '$apply_preset'         => DI::l10n()->t('Toggle closed network mode'),
        '$form_security_token'  => BaseAdmin::getFormSecurityToken('admin_addons_details'),
    ]);
}

function schoolnetwork_addon_admin_post()
{

    if (($_POST['page_site'] ?? '') === 'apply_preset') {
        $enable = !DI::config()->get('schoolnetwork', 'enabled');
        schoolnetwork_apply($enable);
        DI::sysmsg()->addInfo($enable
            ? DI::l10n()->t('Closed network mode enabled.')
            : DI::l10n()->t('Closed network mode disabled.'));
        return;
    }

    if (($_POST['page_site'] ?? '') === 'save') {
        $wanted  = !empty($_POST['enable_closed']);
        $current = (bool) DI::config()->get('schoolnetwork', 'enabled');
        if ($wanted !== $current) {
            schoolnetwork_apply($wanted);
            DI::sysmsg()->addInfo($wanted
                ? DI::l10n()->t('Closed network mode enabled.')
                : DI::l10n()->t('Closed network mode disabled.'));
        }

        $tx = DI::config()->beginTransaction();
        $tx->set('schoolnetwork', 'cron_guard', !empty($_POST['force_cron_guard']));
        $tx->set('schoolnetwork', 'notify_admin', !empty($_POST['notify_admin']));
        $tx->set('system', 'allowed_email', trim((string) ($_POST['allowed_email'] ?? '')));
        $tx->set('config', 'max_registered_users', (int) ($_POST['max_registered_users'] ?? 0));
        $tx->commit();

        DI::sysmsg()->addInfo(DI::l10n()->t('Settings updated.'));
    }
}
