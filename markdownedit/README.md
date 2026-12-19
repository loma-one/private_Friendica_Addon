# Markdown Edit (PoC)

Proof of concept. Keeps a Markdown copy of posts created with the
[Markdown addon](https://github.com/friendica/friendica-addons/tree/develop/markdown),
so they can be edited in Markdown again.

Friendica stores every post as BBCode; the Markdown addon converts the input
on submission. This addon saves the original Markdown input in its own table
(`markdownedit`, keyed by `uri-id`). When the post is opened for editing, the
copy replaces the BBCode body in the edit form. The core is not modified.

## Requirements

- The Friendica addon "markdown" must be installed and activated, otherwise
  this addon cannot be used: "markdownedit" only stores copies of posts that
  are written in Markdown, and the conversion to BBCode is done by "markdown".
- "Enable Markdown parsing" must be active in the Markdown addon settings of
  the user account.
- After updating the addon file, deactivate and reactivate the addon.

## Scope

- Works for posts and comments created through the web interface and the
  compose page, including the edit modal in SPA mode.
- Posts created through external clients (API) get no Markdown copy.
- Posts created before this addon was installed have no Markdown copy and are
  edited as BBCode.

## Storage and deletion

- The Markdown copy is kept as long as the post's `item-uri` entry exists.
- When a post is deleted, Friendica keeps the `item-uri` entry until all
  references are gone (soft delete, other copies on the node, federation).
- Once the `item-uri` entry is removed by the core, a cron job of this addon
  deletes the corresponding Markdown copy on the next worker run.
- The addon therefore never stores copies of posts that no longer exist in
  the system. This requires the Friendica worker to be active.

## Compatibility

- Tested with Friendica 2026.11-dev.
- Checked against Friendica 2026.08-rc: all used hooks and APIs
  (`post_local_start`, `post_local_end`, `template_vars`, `cron`) are present
  there with the same payload shapes.

## Renaming from "markdownpost"

If the previous PoC "markdownpost" was installed, deactivate and uninstall it
first. Uninstalling removes its `markdownpost` table; the renamed addon uses
its own `markdownedit` table. The posts themselves are not affected.

## Uninstalling

Deactivating and uninstalling the addon removes the `markdownedit` table with
all stored Markdown copies. The posts themselves are not affected.
