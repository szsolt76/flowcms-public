<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/logo-dark.svg">
    <img src="docs/images/logo-light.svg" alt="FlowCMS" width="320">
  </picture>
</p>

<p align="center"><b>A fast, secure content management system with a live visual editor.</b></p>

<p align="center">
  <a href="https://github.com/szsolt76/flowcms-public/releases/latest">Download</a> ·
  <a href="#installation">Installation</a> ·
  <a href="README.md">Magyar</a>
</p>

![The FlowCMS live editor](docs/images/szerkeszto.webp)

FlowCMS is for building websites and blogs, and with the Pro add-on also online shops and appointment booking. You edit each page exactly as visitors will see it: drag in
elements, change the text, and see the result right away. It runs on your own hosting or server, with no plugins to
collect and no coding needed.

> The admin interface is currently in Hungarian only. The websites you build can be in any language, or several.

## Features

**Editing**
- Live drag-and-drop editor with more than 70 elements: text, images, galleries, sliders, tabs, pricing tables, maps, forms, charts, a PDF viewer and more
- Editable headers, footers, sidebars, menus (including mega menus) and scheduled pop-ups
- Revisions, drafts and scheduled publishing

**Design**
- 29 built-in themes, each with its own header, footer and sample content, with live preview
- Custom themes with colours, fonts, export and import
- Locally hosted Google Fonts and mobile-friendly pages

**Content and visitors**
- Pages, posts, categories, media library, search, event calendar and forms
- Multilingual sites with machine translation assistance
- Cookie consent management
- Cookieless visitor statistics that store no IP addresses

**Operation**
- Static cache: the web server delivers finished pages without running PHP
- Users, roles and detailed permissions
- Backup and restore, including to WebDAV storage such as Nextcloud
- One-click updates from the admin interface

**Pro add-on** (separate package, with a paid licence)
- **Online shop**: products and variants, cart, coupons, card payments (SimplePay), invoicing (Számlázz.hu), FOXPOST parcel lockers, CSV and XLSX product import. The payment, invoicing and delivery services are Hungarian.
- **Appointment booking**: services, staff, working hours and a booking calendar
- **Knowledge base**: a help centre with categories, search and feedback

## Screenshots

| | |
|---|---|
| ![Website with the Vándor theme](docs/images/weboldal.webp)<br>Website with the Vándor theme | ![Dashboard](docs/images/vezerlopult.webp)<br>Dashboard |
| ![Online shop](docs/images/webaruhaz.webp)<br>Online shop (Pro) | ![Appointment booking](docs/images/foglalas.webp)<br>Appointment booking (Pro) |
| ![Knowledge base](docs/images/tudasbazis.webp)<br>Knowledge base (Pro) | ![Themes](docs/images/temak.webp)<br>A selection of the built-in themes |

## Installation

**Requirements:** PHP 8.3 or newer (`pdo_sqlite` or `pdo_mysql`, `mbstring`; `zip` and `curl` for updates, `gd` for
image resizing) and Apache or Nginx. The database can be SQLite, MySQL or MariaDB.

1. Download the [latest release](https://github.com/szsolt76/flowcms-public/releases/latest) (*Source code (zip)*) and unpack it on your hosting.
2. Point the web server's document root to the `public/` folder. If your hosting does not allow that, the included `.htaccess` redirects there on Apache.
3. Make the `config/`, `storage/` and `public/` folders writable by the web server. One-click updates need the other files to be writable too.
4. Open the site in your browser and follow the setup wizard.

There is an Nginx example in [`deploy/nginx.conf.example`](deploy/nginx.conf.example). For scheduled tasks
(recommended), run `php bin/cron.php` regularly, for example every 5 minutes.

To try it on your own computer:

```bash
php -d upload_max_filesize=20M -d post_max_size=25M -S 127.0.0.1:8000 -t public bin/dev-router.php
```

Then open <http://127.0.0.1:8000>.

## Updates

In the admin interface, open **Beállítások → Frissítés** (Settings → Update). FlowCMS checks this repository for a new
release and installs it with one click. It backs up the replaced files first and restores them if anything goes wrong.
Your settings, uploads and content are left alone.

## Pro add-on

The code of the online shop, appointment booking and knowledge base is not in this repository. You receive it as a
separate ZIP file along with your licence key. To install it:

1. Unpack it: it contains a `pro` and a `public` folder.
2. Copy both into your FlowCMS folder. `public` merges with the existing one, so do not delete anything from it.
3. Enter your licence key under **Beállítások → Licenc** (Settings → Licence). The database is extended automatically.

FlowCMS updates leave the add-on and its data alone. New versions of the add-on are copied over the same way.

## Licence

| Tier | What it covers |
|---|---|
| **Free** | No key needed; everything in this repository |
| **Supporter** | For supporters of FlowCMS, on any domain; does not include the Pro add-on |
| **1 domain** | Includes the Pro add-on, on one website, for 1 year or forever |
| **Unlimited domains** | Includes the Pro add-on, on any number of websites, for 1 year or forever |

More information: [flowsoft.hu](https://flowsoft.hu).

© FlowSoft. All rights reserved. The bundled third-party components (Leaflet, PDF.js) are available under their own
licences; see the `public/assets/vendor/` folder.
