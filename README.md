# Staff

Your helpers get exactly the rights they need, and not one more. Out of the box somebody on a Pterodactyl panel is either a full
administrator or nobody. Staff adds what lies between: roles.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The roles of a panel, with their people and places](art/page.webp)

## What you get

- **Roles** with a name, a color and rights. Each right is a plain sentence, in groups: servers of others, console, start and stop, people, nodes, addresses,
  eggs, databases, settings, extensions, activity.
- **Reading the console, typing commands, start, restart, stop and force to stop** are rights of their own. The ready role *Helper* reads and
  restarts, nothing more.
- **Four ready roles** to take and change: viewer, helper, support, technician.
- **Limits.** A new role counts for chosen nodes, eggs, owners or servers. It can count everywhere too, and before a powerful one is saved
  like that, one sentence says how many servers that is. Servers of administrators are left out
  until you say otherwise.
- **Time.** Give a role for a day, a week or until a date. The person gets a mail before it ends (three days before, or when a quarter
  of a shorter time is left). Then it is gone.
- **Who may do what**: all roles next to each other, with their people, places, end dates and API keys. **What they did**: every entry with person, role and server.
- **See the panel as this role.** You stay yourself, nobody else's account is used, and nothing can be changed until you stop.
- For helpers a page of their own, *Account, Staff*, with everything their role allows, where and until when. Console, files, backups, databases, network and startup open on the
  normal pages of the server.
- Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese.

## Every feature in pictures

### Begin with a ready role

Four ready roles say what they can do. Take one, change it and save it, or start with an empty one.

![The card with the four ready roles](art/ready.webp)

### Choose the rights

Every right is a plain sentence, sorted in groups.

![A role being changed, with its rights as checkboxes](art/role.webp)

### Say where the role counts

Everywhere, or only for chosen nodes, eggs, owners or servers. Servers of administrators are left out until you say otherwise.

![The part of a role that limits it to two servers](art/limits.webp)

### Give a role

Choose the person, the role and when it ends.

![The card that gives a role until a date](art/give.webp)

### See who has a role

![The tab People with one helper and the end of the role](art/people.webp)

### See who may do what

All roles stand next to each other.

![The table of roles and rights](art/overview.webp)

### See what they did

Every entry says who, with which role and on which server.

![The list of things a helper did](art/trail.webp)

### See the panel as a role

You stay yourself and nothing can be changed until you stop.

![The helper page seen as a role, with a bar at the top](art/look.webp)

### Work as a helper

The page Staff in the account shows what the role covers: servers, and people, nodes, eggs and the log if the role allows them.

![The page Staff of a helper with a list of servers](art/desk.webp)

### See what the role allows

![The opened list of rights of a helper](art/desk-rights.webp)

### Find a person

With the right to see people, a helper searches by name or e-mail address. An administrator cannot be changed by a helper.

![The helper page with one person found, marked as administrator](art/desk-people.webp)

### Open a server

Console, files and the other pages of the server open as far as the role goes.

![The console of a server of somebody else, opened by a helper](art/server.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The roles in Arabic, laid out right to left"> <img src="art/phone.webp" width="26%" alt="The page of a helper on a phone">

## Install

    byp install https://github.com/byteprinthq/staff

Then: Admin, Staff. Take a ready role, look through its rights, save, and give it to somebody under *People*. Only administrators see
this page, and only in the browser: an API key cannot hand out roles.

## Through Zrzur

With Zrzur Bot, a person hears through Zrzur when a role is given or changed, taken away, ends soon or has ended; the letter about a role that ends soon stays the choice of the person. The administrator can have the same told in a room. Without Zrzur Bot only that letter is sent, as before.

## How it keeps the panel safe

- The panel asks at two doors who may pass: "is this an administrator?" and "does this person belong to the server?". Staff stands at
  both. It holds a list of routes that roles can open. **Whatever is not on the list stays closed**, also new routes of a later panel and
  all routes of other extensions.
- Answers are cut down to named fields. A new field, or one of another extension, does not reach helpers until somebody has added it here.
- What helpers send is built anew from the fields their role may set. Everything else keeps the value it has.
- The role is read from the database with every request. Taken away, run out or changed counts from the next click, for pages and API
  keys. Nodes are told as well: they close open consoles of that person, also when a server gets another owner or node and leaves the
  limits of the role. The key for a console never outlives the role.
- Nobody gives themselves more. A role does not suspend, resize or delete servers the person owns or was invited to.
- Without the right to see people, a search finds servers by name, ID and description, never by an e-mail address.
- If your panel asks administrators for two-factor sign-in, it asks people with a role too. Until then the role is
  asleep; what somebody has as owner or invited person goes on.

No role, whatever you tick, can:

- make anybody an administrator, change an administrator, or change somebody who has a role,
- make roles or hand them out,
- see the key of a node, the password of a database, the start line variables an owner cannot see, or the settings for mail,
- change e-mail addresses or passwords of people (they can only have a mail sent to the person),
- install, remove, switch or set up extensions and themes,
- use the application API.

## What is not possible

- **The panel's own admin pages stay closed for helpers.** The browser part of the panel knows only "administrator or not", and its pages
  would show buttons that a helper cannot use. That is why helpers have their own page. It covers servers, people, nodes, addresses,
  eggs, the general settings, the list of extensions and the log. Locations, mounts, database hosts, themes, API keys of others,
  moving servers and creating nodes or eggs stay with administrators.
- **Stop without force** has its button on the page of the helper, not in the console: there the node knows only one right for both.
- The panel's page "Access Denied" cannot carry a sentence of ours.
- Eggs, nodes and settings can only be changed in part: nothing that runs commands, leads the panel to another address or weakens safety.
- Helpers cannot use SFTP, schedules, or the user list of somebody else's server.
- The panel's quick search and its "servers of others" switch are for administrators only. Helpers search on their own page.
- Other extensions keep their pages closed for helpers, also on servers a helper can open.

## Good to know

- Files are powerful. Somebody who may change files of a server can run programs in it and read passwords that stand in its files.
- *Restart* also starts a server that is off. That is how the node works.
- Links to download or upload a file are made by the panel and live for up to 15 minutes. One that was opened before a role ended still
  works until then.
- *See the panel as this role* writes nothing: every request that would change something is refused, for your own account too.
- The activity log of the panel keeps what helpers do with the role in it. Owners see on their server that somebody from the team was there.
- One person has one role. Rights as owner or subuser of a server stay as they are, the role comes on top.
- A role that covers more than some servers sees people and nodes only as far as they belong to those servers. To change a node, an egg or
  a person, it has to be named in the limits.

## API

With *Also with API keys* switched on, keys that helpers make under *Account, API* work for the same routes of `/api/admin` and
`/api/client` as in the browser, never for more. `GET /api/client/extensions/staff` says which role a key has.

## What leaves the panel

Nothing. Two mails go through the mail settings of your panel: the one before a role ends, and the one for a new password.

## Removing it

    byp remove staff

**All roles are deleted, and nobody has one after a new install.** Everybody is again what they were before: administrator, owner, invited or
nobody. Consoles that helpers have open are closed. The entries in the activity log stay, they belong to the panel.

Remove it while it is on. If you switch it off first, it cannot clean up: consoles are closed, but the tables `staff_roles` and
`staff_members` stay, and the same people have their roles again after a new install. `byp` says so when it happens.

## Development

    node ../node_modules/typescript/bin/tsc -p .
    node scripts/words.mjs
    php tests/routes.php     inside a test panel: every admin and client route, as each role and as nobody, compared with tests/allowed.txt
    php tests/rules.php      inside a test panel: limits, secrets, forbidden changes, looking as a role
    php tests/counter.php    inside a test panel: what somebody does elsewhere does not use up the limits of Staff
    php tests/edges.php      inside a test panel: end dates in three time zones, own servers, searching, single rights, traces

All of them work inside short database transactions that are rolled back. The first takes about fifteen minutes, says every ten seconds where
it is, and runs in parts: `php tests/routes.php helper look`.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
