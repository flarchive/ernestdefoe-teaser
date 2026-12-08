# Teaser

Premium discussions stay visible in lists and tag pages, but only members read
them in full. Everyone else — guests included, and Google, which gets exactly
what a guest gets — sees the opening lines of the first post fading into an
editable box, and no replies.

No payment provider is involved. A member is someone in a group you assign by
hand.

![A guest sees the opening lines fade into the box](screenshots/guest.png)

## What it does

- **Premium tags.** Discussions carrying any tag you select in the admin are
  premium. Titles, excerpts and list entries stay public: the discussion is not
  hidden.
- **Teaser.** A non-member opening a premium discussion sees the first post
  cut to 2, 3, 4 or 5 lines (picked in admin, 3 by default) and the last line
  fades out into the box. About 120 characters a line are sent; the rest of the
  first post and every reply never leave the server.
- **No replies.** Non-members cannot reply; the API refuses the post, not just
  the button. Premium members, admins and anyone granted the bypass permission
  (moderators get it on install) can read and reply normally.
- **The box.** Heading, message, bullet points (one per line, with a check
  mark), and up to two buttons with your own text and links, such as
  "Purchase now" and "Browse all benefits". Guests and logged-in non-members
  each get their own buttons and an optional heading and message of their own.
  All of it is edited on the extension's admin page.

  ![A logged-in member who isn't premium, in dark mode](screenshots/member-dark.png)
- **Same for everyone.** There is no crawler branch, no user-agent check and no
  hidden field a crawler sees. Guests and search engines receive identical
  responses.

![Premium discussions stay in every list](screenshots/list.png)

<img src="screenshots/phone.png" width="300" alt="A guest on a phone"> <img src="screenshots/phone-member.png" width="300" alt="A member on a phone">

![The settings](screenshots/admin.png)

## Requirements

- Flarum 2.0 or newer
- `flarum/tags` to pick premium tags (without it nothing is gated)

## Install

```sh
composer require ernestdefoe/teaser
php flarum extension:enable ernestdefoe-teaser
```

Then open the extension's page in the admin:

1. Pick the **premium tags**.
2. Pick the **premium group**. Create it first if needed; membership is manual.
3. Moderators get **Read and reply in premium discussions** on install;
   change that on the Permissions page.
4. Pick how many **opening lines** show (2–5).
5. Write the box: heading, message, bullet points, and for guests and for
   logged-in members a main button and an optional second one (each audience
   can have its own heading and message too). With no link on the guest's main
   button, it opens the log-in window and a sign-up link sits beside it.
6. Save.

## Does the content leak?

No, by design and by test. Everything is withheld on the server:

- **Replies** are left out of every post query (the discussion page, the
  post list, profiles, search, includes) for anyone outside the premium
  group. Their own posts stay visible to their authors.
- **The first post** renders as its opening lines wherever it is rendered:
  the API, the page Google and no-JS visitors get, emails and feeds.
- **Search** can't be used to test whether the hidden text has a word: for
  those readers, premium posts aren't searchable. Titles are.
- **Other extensions** that add text of their own to discussions or posts
  (excerpts, last replies) are filtered by allow-list in the API response.
- **SEO tags** (fof/seo, og-image, JSON-LD) on a premium discussion's page
  are replaced with the same opening lines a guest sees.
- **Notifications** (replies to followed discussions, mentions, follow-tags)
  are not sent to anyone who couldn't read the post.
- **Replies** are refused by the permission gate, not only hidden by the UI.
- **Realtime** pushes on the public channel carry no premium text.

Google gets exactly what a guest gets: there is no crawler path.

## Markdown and formatting in the teaser

The teaser is plain text: tags are stripped and entities decoded before the
cut, so a truncated `<a>` or `<strong>` can never break the page. Links, bold
and images are therefore not part of the teaser. That is deliberate — the
teaser is a taste, not a copy of the post.

## Development

```sh
cd js && npm install && npm run build
```

`js/dist` is committed: installs from Packagist need the built bundles.

Tests:

```sh
composer install
composer test:unit
composer test:setup   # once; DB_DRIVER=mysql|pgsql|sqlite
composer test:integration
```

The integration tests check, for a guest, a logged-in member, a premium
member, a moderator and an admin, every way the hidden text could leave:
API, page HTML and head tags, search, other extensions' fields,
notifications, replies, and the query count (no N+1).

## Credits

Started by Karl of Link Robins, who handed it over to be finished and maintained here.
