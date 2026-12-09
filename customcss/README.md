# customcss

Addon for Friendica: users and the admin can inject their own CSS without
modifying the theme.

## Features

- **User CSS:** Each user writes their own CSS under
  *Settings → Addons → Custom CSS*. It is applied only to their own account
  and has to be enabled by the user.
- **Admin CSS:** Optional server-wide CSS, configured under
  *admin/addons/customcss*.
- **Help page:** A plain HTML help page for users ships with the addon and is
  linked from the settings form (opens in a new tab).

## How it works

The CSS is stored in the config/pconfig tables and injected directly as a
`<style>` block through the `head` hook. It is not loaded via
`Page::registerStylesheet()`, so there is no browser cache problem: changes
apply immediately, without a hard reload.

Hooks used: `head`, `addon_settings`, `addon_settings_post`. Registered with
`__FILE__`, as required by `Hook::callSingle()`, which loads the addon file
on every request and deletes hook rows whose file path is invalid.

## Security

User CSS is passed through a sanitizer that removes:

- `</style` sequences (prevents breaking out of the style block)
- `@import` rules
- `javascript:` and `vbscript:` URLs
- legacy IE constructs (`expression()`, `behavior()`)

Normal styling, including `https://` and `data:` resources, is not affected.
User CSS only ever reaches the account of the user who entered it.

## Requirements

- Friendica 2026.08 or later (PHP 8.2+)
- No further dependencies, no database migrations, no JavaScript

## Installation

1. Copy `customcss.php` and `customcss-help.html` into `addon/customcss/`.
2. Enable the addon in the admin panel.
3. After every update of `customcss.php`, disable and re-enable the addon
   once, so the hook registrations are refreshed.
