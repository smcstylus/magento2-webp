<?php
/**
 * SMCstylus_Webp – Help page block.
 *
 * The manual. Content only: the shared template in SMCstylus_MainCore turns
 * these sections into the page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-webp
 */

declare(strict_types=1);

namespace SMCstylus\Webp\Block\Adminhtml\Help;

use SMCstylus\MainCore\Block\Adminhtml\AbstractHelp;

class Index extends AbstractHelp
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_Webp';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-image-line';
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_webp']);
    }

    /**
     * @inheritdoc
     */
    public function getAboutUrl(): ?string
    {
        return $this->getUrl('smcwebp/about/index');
    }

    /**
     * @inheritdoc
     */
    public function getDocSections(): array
    {
        return [
            [
                'id' => 'overview',
                'title' => (string)__('Overview'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('The module serves the images of pub/media as WebP, which is usually smaller than the JPEG or PNG it comes from. It does so without ever converting an image while a page is built: a background job writes a WebP copy next to each image, and a page is rewritten to use that copy only when it exists.')],
                    ['type' => 'p', 'text' => (string)__('The copy is called the twin of the image. It has the name of the image plus .webp, in the same folder: a/b/photo.jpg has the twin a/b/photo.jpg.webp, and logo.png has logo.png.webp. A jpg and a png with the same base name never share a twin.')],
                    ['type' => 'p', 'text' => (string)__('On the page each image becomes a picture element with a WebP source, and the original img tag inside it stays exactly as it was. Browsers that read WebP take the source; older browsers, crawlers and feeds keep using the img.')],
                    ['type' => 'code', 'text' => '<picture><source type="image/webp" srcset="/media/a/photo.jpg.webp"><img src="/media/a/photo.jpg" alt="..."></picture>'],
                ],
            ],
            [
                'id' => 'how',
                'title' => (string)__('How it works'),
                'blocks' => [
                    ['type' => 'ol', 'items' => [
                        (string)__('A store view page is built. The module looks at every img in the body whose src points into pub/media and ends in .jpg, .jpeg or .png. It only checks whether the twin file exists and is fresh.'),
                        (string)__('Where the twin exists, the img is wrapped in a picture element. Where it does not, the img is left alone and the image is put in the backlog (at most 50 images per page, in one database statement).'),
                        (string)__('Cron runs the conversion job every minute. It takes the waiting images, converts them one by one within the time limit of the settings, and records the result.'),
                        (string)__('The next time the page is built, the twin is there and the picture element appears. Because Magento stores the page in the full page cache after the rewrite, a cached page costs nothing extra.'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('A twin is fresh when it exists, is not empty and is not older than its image. When an image is replaced, its old twin is ignored, the image goes back to the backlog and cron writes a new twin.')],
                    ['type' => 'note', 'text' => (string)__('A new image therefore shows as a plain img once: until cron has converted it and the page is built again. Clean the page cache to see it sooner.')],
                ],
            ],
            [
                'id' => 'start',
                'title' => (string)__('Getting started'),
                'blocks' => [
                    ['type' => 'ol', 'items' => [
                        (string)__('Make sure the Magento cron runs. Check the About page after a few minutes: it shows the last conversion run.'),
                        (string)__('Optional: bin/magento smcstylus:webp:status shows which converter would be used. If it says gd and the server has no cwebp, bin/magento smcstylus:webp:install-cwebp downloads a checked copy.'),
                        (string)__('If an older WebP module left x.webp files next to the images, adopt them: bin/magento smcstylus:webp:adopt --dry-run, then without --dry-run.'),
                        (string)__('Queue the folders that matter now, for example bin/magento smcstylus:webp:convert --path=wysiwyg --path=logo. Everything else is queued by the pages that show it.'),
                        (string)__('Set Serve Images as WebP to Yes on one store view (configuration scope: store view), save, and clean the config and full_page caches. Check the page source for picture elements.'),
                        (string)__('Repeat for the other store views. To go back, set it to No and clean the full_page cache; the pages are then identical to those without the module.'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('The web server must send .webp files as image/webp. Most setups already do; if not, add the type for .webp to the media folder rules.')],
                ],
            ],
            [
                'id' => 'settings',
                'title' => (string)__('Settings'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Stores > Configuration > SMCstylus > SMCstylus WebP.')],
                    ['type' => 'p', 'text' => (string)__('The Server Status block at the top of that page is read only and starts no program. It shows whether PHP GD can write WebP, whether PHP may start programs (proc_open), the cwebp of the server, the one the module downloaded and the custom one of app/etc/env.php (set or not, valid or not), the encoder the last cron run used, the backlog and the free disk space.')],
                    ['type' => 'table', 'head' => [(string)__('Setting'), (string)__('Default'), (string)__('What it does')], 'rows' => [
                        [(string)__('Serve Images as WebP'), (string)__('No'), (string)__('Store view scope. Turns the page rewrite on or off, and the recording of images that still lack a twin. Off leaves the page as it would be without the module.')],
                        [(string)__('WebP Quality'), '80', (string)__('40 to 95. Used for images converted from now on; existing twins are not encoded again.')],
                        [(string)__('Encoder'), (string)__('Automatic'), (string)__('Default scope. Automatic uses a cwebp when there is one and PHP GD otherwise. cwebp only converts nothing while no cwebp is usable, and says why in Server Status, the About page and the log. PHP GD only never starts a program.')],
                        [(string)__('Seconds per Cron Run'), '20', (string)__('5 to 55. The time one cron run may spend; it stops starting new files after that. At most 300 files are converted per run.')],
                        [(string)__('Stop Below This Free Disk Space (MB)'), '4096', (string)__('Conversion pauses, with one line in the log, when the disk of pub/media has less free space than this, and resumes by itself.')],
                        [(string)__('AJAX Blocks to Rewrite'), 'category.products,search.result', (string)__('Layout block names, comma separated, whose HTML is loaded by AJAX (layered navigation, search) and rewritten too. Empty turns it off.')],
                    ]],
                ],
            ],
            [
                'id' => 'converters',
                'title' => (string)__('Converters'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('The first one that works is used, in this order:')],
                    ['type' => 'ol', 'items' => [
                        (string)__('A cwebp installed on the server (/usr/bin, /usr/local/bin or the PATH).'),
                        (string)__('A cwebp the module downloaded with install-cwebp (libwebp 1.6.0, then 1.5.0, from the official download site, checked against a pinned SHA-256), or, when a custom cwebp is set in app/etc/env.php, that binary instead; it needs its SHA-256.'),
                        (string)__('PHP GD with WebP support. Slower than cwebp, and it needs no program installed.'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('A binary that does not answer -version is skipped. If PHP cannot start programs (proc_open is disabled), only GD is used, and install-cwebp stops before downloading anything. A downloaded or custom binary runs only when its SHA-256 matches; the cwebp of the server (/usr/bin, /usr/local/bin, PATH) is used as installed, after the -version check. The module never uses a binary from vendor or pub.')],
                    ['type' => 'p', 'text' => (string)__('A custom cwebp is set only in app/etc/env.php, by someone with shell access, and on purpose not in the admin: whoever can open the admin configuration must not be able to make the server run a program. Add this, with the SHA-256 of the binary (sha256sum /home/<user>/bin/cwebp):')],
                    ['type' => 'code', 'text' => "'smcstylus' => [\n    'webp' => [\n        'custom_cwebp' => [\n            'path' => '/home/<user>/bin/cwebp',\n            'sha256' => '<64 hexadecimal characters>',\n        ],\n    ],\n],"],
                    ['type' => 'p', 'text' => (string)__('The path must be absolute and the hash 64 hexadecimal characters. If either value is not valid, the custom cwebp is refused with the reason "custom: invalid env.php value", the downloaded one is not used in its place, and PHP GD takes over. A path without a hash that matches the binary is refused the same way.')],
                    ['type' => 'p', 'text' => (string)__('The Encoder setting narrows the list above: PHP GD only skips every cwebp and never starts a program; cwebp only never falls back to PHP GD.')],
                    ['type' => 'note', 'text' => (string)__('The About page shows the converter the last conversion run used, and the result of the last download separately: a failed download does not hide a copy that still works.')],
                ],
            ],
            [
                'id' => 'commands',
                'title' => (string)__('Commands'),
                'blocks' => [
                    ['type' => 'table', 'head' => [(string)__('Command'), (string)__('What it does')], 'rows' => [
                        ['smcstylus:webp:status', (string)__('Shows the converter in use, the downloaded cwebp, GD, the store views, the backlog, the last run, the disk and, for each folder of the product image cache, how many images and twins there are. Changes nothing.')],
                        ['smcstylus:webp:install-cwebp [--candidate=VERSION] [--remove]', (string)__('Downloads, checks and tests the pinned cwebp into var/smcstylus/webp/bin. --remove deletes it. Only from the command line, never from a web request.')],
                        ['smcstylus:webp:adopt [--path=FOLDER] [--drop-legacy] [--dry-run]', (string)__('Adopts the WebP files an older module left next to the images. See the next section.')],
                        ['smcstylus:webp:convert [--path=FOLDER] [--seconds=N] [--limit=N] [--retry-failed] [--dry-run]', (string)__('Without --path it converts the backlog now (120 seconds and 500 files by default). With --path it first queues the images of those folders under pub/media that have no twin; a folder that does not exist is skipped with a warning. --retry-failed puts failed, not-smaller and refused images back in the queue. It takes the same lock as cron, so two runs never overlap.')],
                    ]],
                    ['type' => 'p', 'text' => (string)__('adopt and convert accept --dry-run and report what they would do. Exit code 0 means success.')],
                    ['type' => 'p', 'text' => (string)__('With --path, convert queues at most --limit images per run (500 by default) and says when more remain; run it again for the next batch.')],
                ],
            ],
            [
                'id' => 'adopt',
                'title' => (string)__('Adopting WebP files of an older module'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Some modules write photo.webp next to photo.jpg. adopt reuses those files without encoding them again, in two phases.')],
                    ['type' => 'h3', 'text' => (string)__('Phase 1: link')],
                    ['type' => 'p', 'text' => (string)__('smcstylus:webp:adopt makes a hard link photo.jpg.webp to each photo.webp (no data is copied; it takes seconds) and records it in the backlog as done. It adopts only files that are valid WebP, not empty, not older than the image, smaller than the image, with the same width and height, and that have a single jpg or png parent. Files that do not qualify are reported and never changed. By default it looks in catalog/product/cache, wysiwyg, logo, smcstylus and amasty; --path chooses other folders.')],
                    ['type' => 'h3', 'text' => (string)__('Phase 2: drop the old names (optional)')],
                    ['type' => 'p', 'text' => (string)__('smcstylus:webp:adopt --drop-legacy removes the old photo.webp names, but only under catalog/product/cache, where Magento generates the files and no content links to them. Elsewhere it reports kept-outside-cache and removes nothing. Files that are invalid, ambiguous or not adopted are never deleted. The hard links cost no disk space, so this phase can be skipped.')],
                    ['type' => 'warn', 'text' => (string)__('Run phase 2 only after the older WebP module is disabled on every store view. Then clean the full_page cache and purge the CDN, because pages and external links may still point to the old names.')],
                ],
            ],
            [
                'id' => 'opt-out',
                'title' => (string)__('Leaving an image out'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('An img with the class no-webp (any case, among other classes) or with the attribute data-no-webp is never wrapped, never put in the backlog and never converted.')],
                    ['type' => 'code', 'text' => '<img src="{{media url="wysiwyg/chart.png"}}" class="no-webp" alt="...">'],
                ],
            ],
            [
                'id' => 'scope',
                'title' => (string)__('What is rewritten and what is not'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Rewritten: img tags in the body of storefront pages, and the HTML of the AJAX blocks named in the settings, whose src is a jpg, jpeg or png of this store pub/media.')],
                    ['type' => 'p', 'text' => (string)__('Variant images: the JSON of configurable products and of the swatch media gallery gets a _webp key next to each image URL that has a twin (thumb_webp, img_webp and full_webp; large_webp, medium_webp and small_webp). Core scripts ignore these keys; a theme gallery that reads them can show WebP.')],
                    ['type' => 'p', 'text' => (string)__('Left alone, always:')],
                    ['type' => 'ul', 'items' => [
                        (string)__('The head, scripts, styles, comments, and img tags already inside a picture element.'),
                        (string)__('og:image and structured data, e-mails, the admin, REST and GraphQL responses, and the media resizer get.php.'),
                        (string)__('An img with srcset or sizes, with a src that has a query string, that points to another host, or is an svg, gif or webp.'),
                        (string)__('Pages whose body is over 2 MB, and img tags over 4096 bytes.'),
                        (string)__('Images in the private media folders: customer, customer_address, downloadable, custom_options, import, tmp and captcha.'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('If anything goes wrong while rewriting, the original HTML is sent and one warning is logged.')],
                ],
            ],
            [
                'id' => 'theme',
                'title' => (string)__('For theme developers'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Markup that is not part of a page body, or that a template builds itself, can use the Picture view model of this module (ViewModel/Picture.php). Its methods are isEnabled(), twinUrl($url), which returns the URL of the fresh twin or null, and picture($imgTag), which returns the img wrapped in a picture element or unchanged. Images already in a picture element are never wrapped twice.')],
                    ['type' => 'p', 'text' => (string)__('The module adds the smc_webp argument (this view model) to the product.info.media.image block of the product page, so a theme template reads $block->getData(\'smc_webp\') and must null-check it: without the module, or with it disabled, the value is null and the template prints the plain img.')],
                    ['type' => 'code', 'text' => '<argument name="smc_webp" xsi:type="object">SMCstylus\Webp\ViewModel\Picture</argument>' . "\n\n" . '$webp = $block->getData(\'smc_webp\');' . "\n" . 'echo $webp->picture($imgTag);'],
                    ['type' => 'p', 'text' => (string)__('The module adds no JavaScript, no inline script or style and no storefront route, and leaves loading and fetchpriority to the theme.')],
                ],
            ],
            [
                'id' => 'safety',
                'title' => (string)__('Safety limits'),
                'blocks' => [
                    ['type' => 'ul', 'items' => [
                        (string)__('Paths from URLs are checked against the media folder and the private folders before anything is read, and again before anything is written.'),
                        (string)__('A twin is written to a temporary file in the same folder, checked (not empty, a real WebP, smaller than 95% of the image) and renamed into place. An existing twin is never deleted first, and the original image is never changed.'),
                        (string)__('A WebP that would not be smaller than the image is not kept; the image is remembered as left as it is until it changes.'),
                        (string)__('Images larger than 6000 pixels on a side or 36 megapixels are refused.'),
                        (string)__('One conversion run at a time, a time budget, nice priority, a free disk floor, and a failed image is retried three times, an hour apart.'),
                        (string)__('Temporary files older than an hour left by a killed process are removed by the next run.'),
                    ]],
                ],
            ],
            [
                'id' => 'troubleshooting',
                'title' => (string)__('Troubleshooting'),
                'blocks' => [
                    ['type' => 'table', 'head' => [(string)__('What you see'), (string)__('Why and what to do')], 'rows' => [
                        [(string)__('No picture element in the page source'), (string)__('Check that Serve Images as WebP is Yes for that store view and the full_page cache was cleaned. Then check that the image has a twin (bin/magento smcstylus:webp:status), that it is a jpg or png under pub/media, and that its img has no srcset, sizes or no-webp.')],
                        [(string)__('Images stay waiting'), (string)__('The About page shows the last run. If there is none or it is old, the Magento cron is not running. If it says low disk space, free up space or lower the floor in the settings.')],
                        [(string)__('Failed images'), (string)__('The reason is in var/log/smcstylus_webp.log. After fixing it run bin/magento smcstylus:webp:convert --retry-failed.')],
                        [(string)__('An image stays a plain img although it was converted'), (string)__('Its WebP would not have been smaller, so it is left as it is until the image changes, or until you lower the quality and run bin/magento smcstylus:webp:convert --retry-failed.')],
                        [(string)__('install-cwebp fails'), (string)__('The download is for 64-bit Linux and is tested after it is downloaded. If it cannot run on this server, set your own cwebp in app/etc/env.php with its SHA-256 (see Converters), or leave it: GD works without it. With proc_open disabled it stops at once.')],
                        [(string)__('The old image is still shown after it was replaced'), (string)__('Clean the full_page cache and purge the CDN; the new twin is written by the next cron run.')],
                    ]],
                ],
            ],
            [
                'id' => 'limitations',
                'title' => (string)__('Known limitations'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Swatches in product listings: when a visitor picks a colour swatch, the Magento swatch renderer changes only the src of the img. Inside a picture element a browser that supports WebP keeps showing the WebP source of the first image, so the listing image does not change. Workaround: add the class no-webp to the listing images (they then stay plain img elements), or have the theme script update the source element as well.')],
                    ['type' => 'p', 'text' => (string)__('Swatch images loaded by AJAX: the Magento swatch renderer copies only large, medium and small into the gallery items, so the _webp keys of the swatch media gallery do not reach the page gallery. The keys of the configurable JSON do (the renderer keeps those items whole).')],
                ],
            ],
            [
                'id' => 'removal',
                'title' => (string)__('Switching off and removing'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Set Serve Images as WebP to No and clean the full_page cache: pages are served as without the module, and the twin files stay in pub/media. To remove the module, run install-cwebp --remove first, then disable the module, run setup:upgrade and only then remove the code: setup:upgrade drops the backlog table smcstylus_webp_backlog (a work queue only; the drop needs the module files to still be on disk). The twin files (*.jpg.webp, *.jpeg.webp, *.png.webp) and var/smcstylus/webp stay behind and can be deleted by hand, after cleaning the full_page cache and purging the CDN.')],
                ],
            ],
        ];
    }
}
