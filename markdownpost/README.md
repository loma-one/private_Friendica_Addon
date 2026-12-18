# Markdown Post (PoC)

Proof of concept. Keeps a Markdown copy of posts created with the
[Markdown addon](https://github.com/friendica/friendica-addons/tree/develop/markdown),
so they can be edited in Markdown again.

Friendica stores every post as BBCode; the Markdown addon converts the input
on submission. This addon saves the original Markdown input in its own table
(`markdownpost`, keyed by `uri-id`). When the post is opened for editing, the
copy replaces the BBCode body in the edit form. The core is not modified.

## Requirements

- The Friendica addon "markdown" must be installed and activated, otherwise
  this addon cannot be used: "markdownpost" only stores copies of posts that
  are written in Markdown, and the conversion to BBCode is done by "markdown".
- "Enable Markdown parsing" must be active in the Markdown addon settings of
  the user account.
- After updating the addon file, deactivate and reactivate the addon.

## Uninstalling

Deactivating and uninstalling the addon removes the `markdownpost` table with
all stored Markdown copies. The posts themselves are not affected.

