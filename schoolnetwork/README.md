# School Network

Closed network mode for Friendica, e.g. for schools, universities, clubs
and NGOs where only posts from registered members may be visible.

## Important: Connector addons must not be enabled

**Before enabling the mode, all connector addons must be disabled.**
Connector addons (e.g. Tumblr, WordPress, RSS/feed mirrors) fetch content
via external APIs and bypass the federation allowlist (`allowed_sites`).
As long as a connector is active, external content can still enter the
network despite the closed mode, and the isolation is not complete.

Check before enabling: Admin > Addons > all addons in the "Connectors"
category must be "off". Afterwards re-check the active addons regularly,
ideally after every addon update.

## Activation and setup

The closed network mode is switched on **explicitly** on the addon's
admin page (checkbox "Enable closed network mode" or button
"Toggle closed network mode"). Only this step applies the configuration
and activates the cron guard.

## What the mode sets

| Setting | Value in closed mode |
|---|---|
| `system.block_public` | public pages only for logged-in users |
| `system.block_local_dir` | local user directory blocked |
| `system.local_search` | search only for logged-in users |
| `system.display_local_media` | local media not served to visitors |
| `system.newuser_private` | new accounts post privately by default |
| `system.invitation_only` | registration by invitation only |
| `system.directory` | no submission to the global directory |
| `system.relay_scope` | no relay posts |
| `system.allowed_sites` | only the node's own hostname (federation closed) |
| `config.register_policy` | registration requires approval |

Login, logout and password reset remain available in every state. The
cron guard periodically checks the enforced settings and re-applies
deviations (can be disabled, optionally with admin notification).

## Limitations

- A server that was already active in the fediverse does not become
  "invisible" through this mode: old posts and profiles remain stored on
  remote servers, and the node stays listed in directories until those
  entries age out.
- Existing remote contacts are not deleted but freeze (archival after
  `system.archival_days`). When the mode is disabled they reactivate
  through interaction, with some delay.
- The isolation works at the application level. For a hard guarantee it
  can be complemented by firewall rules (do not allow outgoing
  federation connections).
- Switching the mode off restores the Friendica defaults (global directory
  `https://dir.friendica.social`, `relay_scope=all`, open registration
  policy), not the individual state the node had before the mode was
  enabled. If you maintained different values there, re-set them manually
  after switching the mode off.

## Test after first activation

1. `bin/console config system allowed_sites` shows the node's own hostname.
2. As a regular user, try to add an external contact: must be rejected.
3. Communication between two local accounts, notifications and mail
   delivery (invitation, password reset) work.
4. Logged out: no public profiles, posts or search visible, login page
   reachable.
