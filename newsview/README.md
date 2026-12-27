# Newsview

Newspaper-style front page of the server-received news stream, available at `/newsview`.

## Install

Copy to `addon/newsview/` and enable under admin → addons.

## Behaviour

- Shows public posts received by the node (`uid = 0`), newest first, as hero + card grid (Bootstrap 3).
- **No handle list configured:** only account types News/Organisation (`author-contact-type IN (NEWS, ORGANISATION)`).
- **Handle list configured:** account-type check is skipped; only the listed handles are shown.
- Cards: author, text, image, link preview, timestamp. Links open in a new tab. The hero card never shows an image.
- Not logged in → 403, unless the admin enabled public access.

## Admin settings (`/admin/addons/newsview`)

- Public access for external viewers (`newsview.public`)
- Handle allowlist, one Fediverse handle per line (`newsview.handles`)
