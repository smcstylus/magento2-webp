<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# WebP

**Serves the images of `pub/media` as WebP through a `<picture>` element, converted in the background so that no page is ever slowed down by a conversion.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6%20–%202.4.6--p15-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.5-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![Languages](https://img.shields.io/badge/i18n-en%20·%20ro%20·%20fr%20·%20de%20·%20it-0a7bbb)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Features](#features) · [Configuration](#configuration) · [Documentation](https://github.com/smcstylus/magento2-webp#readme)

</div>

---

## What it does

<a href="media/readme/about.png"><img src="media/readme/about.png" alt="The About page: the state of the module on this store, the converter in use, the backlog and the last conversion run" width="900"></a>

<sub>The About page: converter in use, backlog counters, last conversion run and free disk space.</sub>

<table>
<tr>
<td width="33%" valign="top">

### 🖼️ WebP through `<picture>`
Every JPEG and PNG of `pub/media` on a storefront page gets a WebP source. The original `<img>` stays
inside, byte for byte, so older browsers, crawlers and feeds see what they always saw.

</td>
<td width="33%" valign="top">

### ⚡ Nothing converted in a request
A cron job writes a WebP copy next to each image. A page uses the copy only once it exists, and the
rewritten page is what Magento stores in the full page cache.

</td>
<td width="33%" valign="top">

### 🏪 One switch per store view
Turn it on store view by store view and back off in seconds; off gives the page exactly as it would be
without the module.

</td>
</tr>
<tr>
<td valign="top">

### 🛠️ Three converters
The `cwebp` of the server, a `cwebp` the module downloads and verifies, or PHP GD, in that order. A custom
binary (set in `app/etc/env.php`, see below) replaces the downloaded one and needs its SHA-256.

</td>
<td valign="top">

### 🔗 Adopts existing files
The `x.webp` files an older WebP module left next to the images become `x.jpg.webp` hard links: no
copy, no new encoding.

</td>
<td valign="top">

### 🛡️ Safe by construction
Checked paths, private media folders excluded, size, time and disk limits, original files never touched.

</td>
</tr>
</table>

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or later (tested up to 2.4.6-p15)
- PHP 8.1 – 8.5 with GD (WebP support is needed only when no `cwebp` is available)
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) >= 1.10.0
- Magento cron running
- A web server that sends `.webp` files as `image/webp` (most setups already do)

## Install

```bash
composer require smcstylus/module-webp
bin/magento module:enable SMCstylus_Webp
bin/magento setup:upgrade
bin/magento setup:di:compile   # production mode
bin/magento cache:flush
```

First run:

```bash
bin/magento smcstylus:webp:status          # which converter, backlog, disk
bin/magento smcstylus:webp:install-cwebp   # only if status says gd and you prefer cwebp
bin/magento smcstylus:webp:adopt --dry-run # only if an older WebP module left x.webp files
bin/magento smcstylus:webp:convert --path=wysiwyg --path=logo
```

Then **Stores → Configuration → SMCstylus → WebP**: set *Serve Images as WebP* to Yes on one
store view, clean the `config` and `full_page` caches and look for `<picture>` in the page source. The
module is off everywhere until you do this.

**Update:** `composer update smcstylus/module-webp`, then `bin/magento setup:upgrade` and the cache flush.

## Features

**How a page is built.** The module reads every `<img>` of the page body whose `src` points into `pub/media`
and ends in `.jpg`, `.jpeg` or `.png`. If `<image>.webp` (the *twin*) exists, is not empty and is not older than
the image, the tag is wrapped; if not, the tag is left alone and the image is queued (at most 50 per page, one
statement). Cron converts the queue every minute, so a new image shows as a plain `<img>` once.

```html
<picture><source type="image/webp" srcset="/media/a/photo.jpg.webp"><img src="/media/a/photo.jpg" alt="…"></picture>
```

**Variant images.** The JSON Magento builds for configurable products (`images` per child) and for the swatch
media gallery gets a `<key>_webp` next to each image URL that has a twin: `thumb_webp`, `img_webp`, `full_webp`
and `large_webp`, `medium_webp`, `small_webp`. Nothing else in the JSON changes, and a store with the module off
gets it byte for byte. Core scripts ignore the new keys; a theme gallery that reads them can show WebP.

**Leaving an image out.** An `<img>` with the class `no-webp` (any case) or the attribute `data-no-webp` is never
wrapped, queued or converted.

**AJAX.** The HTML of the layout blocks named in the *AJAX Blocks to Rewrite* setting (layered navigation and
search results by default) is rewritten too.

**What is never touched.** `<head>`, scripts, styles, comments, `<img>` already inside a `<picture>`, `og:image`
and structured data, e-mails, the admin, REST and GraphQL, `get.php`, tags with `srcset` or `sizes`, URLs with a
query string or on another host, SVG/GIF/WebP sources, pages over 2 MB and tags over 4096 bytes.

**Theme API.** `SMCstylus\Webp\ViewModel\Picture` offers `isEnabled()`, `twinUrl($url)` and
`picture($imgTag)` for markup a template builds itself. The module adds it as the `smc_webp` argument of
`product.info.media.image`; a theme template null-checks `$block->getData('smc_webp')`.

**Adopting older WebP files.** `bin/magento smcstylus:webp:adopt` hard-links each valid `x.webp` as
`x.jpg.webp`. `--drop-legacy` then removes the old names, only under `catalog/product/cache`; elsewhere it
reports `kept-outside-cache`. Files that are invalid or ambiguous are never deleted. Run phase 2 only after
the older module is disabled on every store view, then clean `full_page` and purge your CDN.

**Commands**

| Command | What it does |
|---|---|
| `smcstylus:webp:status` | Converter in use, downloaded `cwebp`, GD, store views, backlog, last run, disk, twins per folder of the product image cache |
| `smcstylus:webp:install-cwebp [--candidate=VERSION] [--remove]` | Downloads, verifies and tests the pinned `cwebp` (libwebp 1.6.0, then 1.5.0) into `var/smcstylus/webp/bin` |
| `smcstylus:webp:adopt [--path=DIR]… [--drop-legacy] [--dry-run]` | Adopts existing `x.webp` files |
| `smcstylus:webp:convert [--path=DIR]… [--seconds=N] [--limit=N] [--retry-failed] [--dry-run]` | Queues folders and converts the backlog now |

`adopt` and `convert` accept `--dry-run`. `convert --retry-failed` puts failed, not-smaller and refused images
back in the queue (after a fix, after lowering the quality, after a converter became available). A `--path`
folder that does not exist is skipped with a warning; any other bad path stops the command.
With `--path`, `convert` queues at most `--limit` images per run (500 by default) and says when more remain; run it
again for the next batch.

**Safety.** Paths are validated before reading and before writing; a twin is written to a temporary file,
checked (not empty, a real WebP, under 95 % of the image) and renamed into place; images over 6000 px on a side
or 36 megapixels are refused; one conversion run at a time with a time budget, `nice` priority and a free-disk
floor; failed images are retried three times, an hour apart.

## Known limitations

**Swatch images loaded by AJAX.** The Magento swatch renderer copies only `large`, `medium` and `small` into the
gallery items, so the `_webp` keys of the swatch media gallery do not reach the page gallery. The keys of the
configurable JSON do, because the renderer keeps those items whole.

**Swatches in product listings.** When a visitor picks a colour swatch, the Magento swatch renderer changes only
the `src` of the `<img>`. Inside a `<picture>`, a browser that supports WebP keeps showing the WebP source of the
first image, so the listing image does not change. Workaround: add the class `no-webp` to the listing images
(they then stay plain `<img>` elements), or have the theme script update the `<source>` element as well.

## Configuration

*Stores → Configuration → SMCstylus → WebP*

<a href="media/readme/configuration.png"><img src="media/readme/configuration.png" alt="The Server Status group of the configuration: GD, starting programs, encoder, cwebp, backlog and disk space" width="900"></a>

<sub>The Server Status group: what this server can do and what the last cron run used (read only).</sub>

| Setting | Default | Scope |
|---|---|---|
| Serve Images as WebP | No | store view |
| WebP Quality (40–95) | 80 | default |
| Seconds per Cron Run (5–55) | 20 | default |
| Stop Below This Free Disk Space (MB) | 4096 | default |
| Encoder | Automatic | default |
| AJAX Blocks to Rewrite | `category.products,search.result` | default |

**Server Status** (top of the page, read only, starts no program) shows whether PHP GD can write WebP, whether PHP may
start programs (`proc_open`), the `cwebp` of the server, the downloaded one and the custom one of `env.php` (set,
valid), the encoder the last cron run used, the backlog and the free disk space.

**Encoder**: *Automatic* uses a `cwebp` when there is one (server, then downloaded or custom) and PHP GD otherwise;
*cwebp only* converts nothing while no `cwebp` is usable (Server Status, the About page and the log say why, GD is never
a stand-in); *PHP GD only* never starts a program.

### Custom cwebp binary (`app/etc/env.php`)

To use your own `cwebp` instead of the one the module downloads, add this to `app/etc/env.php` (shell access
required), with the SHA-256 of the binary (`sha256sum /home/<user>/bin/cwebp`):

```php
'smcstylus' => [
    'webp' => [
        'custom_cwebp' => [
            'path' => '/home/<user>/bin/cwebp',
            'sha256' => '<64 hexadecimal characters>',
        ],
    ],
],
```

It cannot be set from the admin, on purpose: whoever can open the admin configuration must not be able to make
the server run a program. The path must be absolute and the hash 64 hexadecimal characters; if either is not, the
custom binary is refused (`custom: invalid env.php value`) and PHP GD is used, the downloaded binary does not take
its place. The binary runs only while its SHA-256 matches. Settings saved by version 1.0.0 under
`smc_webp/converter/*` are no longer read.

The About page (**SMCstylus Tools → WebP → About**) shows the state: store views it is on, converter in use,
the downloaded `cwebp` and the outcome of its last download, backlog, last run and free disk. The Help page is
the complete manual.

## Uninstall

Set *Serve Images as WebP* to No and clean `full_page`; pages are then identical to those without the module.
To remove it, in this order:

```bash
bin/magento smcstylus:webp:install-cwebp --remove
bin/magento module:disable SMCstylus_Webp
bin/magento setup:upgrade
composer remove smcstylus/module-webp
```

`setup:upgrade` drops the table `smcstylus_webp_backlog` (it is only a work queue): the declarative schema
removes a table that no enabled module declares when a module's `db_schema_whitelist.json` still lists it, so run
it before `composer remove` while the module's files are on disk. If the code is removed first, delete the table
by hand. The twin files stay on disk and `var/smcstylus/webp` stays too. To delete the twins, first clean
`full_page` and purge your CDN (pages cached before still point at them), then:

```bash
find pub/media \( -name '*.jpg.webp' -o -name '*.jpeg.webp' -o -name '*.png.webp' \) -delete
```

## Where things are

- Admin: **SMCstylus Tools → WebP** (Configuration, Help, About)
- Log: `var/log/smcstylus_webp.log`
- Cron job: `smcstylus_webp_convert`, every minute
- Downloaded binary: `var/smcstylus/webp/bin/cwebp`

## Links

- [Repository](https://github.com/smcstylus/magento2-webp)
- [Documentation](https://github.com/smcstylus/magento2-webp#readme)
- [Changelog](https://github.com/smcstylus/magento2-webp/blob/main/CHANGELOG.md)
- [Issues](https://github.com/smcstylus/magento2-webp/issues)

## License

[MIT](LICENSE) © Mihai Calin Simion · [simion.mihai.calin@gmail.com](mailto:simion.mihai.calin@gmail.com) · [smcstylus.com](https://smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
