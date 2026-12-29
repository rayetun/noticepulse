# Listing screenshots

How `.wordpress-org/screenshot-N.png` is built. Nothing here ships to users:
`/tools`, `/design` and `/screenshots` are all in `.distignore`.

The pipeline: a local development site → raw captures → a layout page in the
banner's colours → the final 1600×1000 PNGs.

```
tools/listing-shots/shots-isolate.php      temporary mu-plugin, capture requests only
tools/listing-shots/make-shot-content.php  demo bars, stats, leads and two pages
tools/listing-shots/auth-cookies.php       6-hour login cookies for admin screens
tools/listing-shots/capture.js             drives Chrome, writes screenshots/listing/*.png
tools/listing-shots/jobs.json              one entry per raw capture
design/screenshots.html                    the layouts, one per #hash
design/fonts/                              Inter (OFL), the only font, as a local file
tools/render.js                            renders a layout to PNG
```

## Running it

The original machine is the Local site `pinspot-dev` (set `NOTICEPULSE_WP` to
another WordPress root). Its PHP CLI needs the site's own `php.ini` for mysqli,
and NoticePulse has no `node_modules`, so point `PUPPETEER_FROM` at any repo
that has `puppeteer-core` (every `@wordpress/scripts` project does).

```sh
PHP="<Local>/lightning-services/php-8.2.x/bin/win64/php.exe -c <Local>/run/<site>/conf/php/php.ini"

# 1. Isolate: copy shots-isolate.php to the site's wp-content/mu-plugins/.
#    Requests with the X-Listing-Shots header then load only NoticePulse and
#    WooCommerce, Twenty Twenty-Five, the "Harbor & Pine" demo store, and the
#    demo tables wp_npdemo_* instead of wp_noticepulse_*. Your own bars are
#    never read or changed. ?npshot=<bar name> narrows a page to one bar.

# 2. Demo content, then cookies (a password while they last: scratch only).
$PHP tools/listing-shots/make-shot-content.php
$PHP tools/listing-shots/auth-cookies.php /tmp/np-cookies.json

# 3. Raw captures at 2x into screenshots/listing/ (gitignored).
SHOTS_COOKIES=/tmp/np-cookies.json PUPPETEER_FROM=../PinSpot node tools/listing-shots/capture.js tools/listing-shots/jobs.json
SHOTS_COOKIES=/tmp/np-cookies.json PUPPETEER_FROM=../PinSpot node tools/listing-shots/capture.js tools/listing-shots/jobs.json hero,list   # just these

# 4. The finals.
for i in $(seq 1 10); do
  PUPPETEER_FROM=../PinSpot node tools/render.js "design/screenshots.html#$i" ".wordpress-org/screenshot-$i.png" 1600 1000 1
done

# 5. Clean up: trash the demo pages and drop the demo tables, then delete the
#    mu-plugin and the cookies.
$PHP tools/listing-shots/make-shot-content.php --clean
```

Then make `== Screenshots ==` in `readme.txt` match, caption N for
`screenshot-N.png`, and **open every final PNG** before pushing. Pushing
`.wordpress-org/**` to `main` runs the assets workflow, which syncs them to SVN
without a version bump. It refuses to run if `main` has code that isn't
released yet, so push screenshots only when `main` matches the stable tag.

## Things that cost time once already

- The editor pages never reach `networkidle0`, so each one waits out the
  2-minute timeout. The capture is still right; it's just slow.
- Styles added by capture.js are lost on a `goto` step, so it adds them again.
- The countdown's end is set relative to now, and the stats run for the last
  30 days, so re-run `make-shot-content.php` before a new capture rather than
  mixing raw files from different days.
- The `welcome10` template's button label starts with 📋 and the coupon bar
  adds its own icon, so it shows two. The demo bar overrides the label.
- The `block-editor` job opens the demo sale page by its post ID, which
  changes whenever the demo pages are made again: `make-shot-content.php`
  prints it as "sale page", so update the URL in jobs.json to match.
- The block editor's floating toolbar covers the text above a selected block,
  so the job hides it; the sidebar still names the block.
- The free-shipping bar's card on All Bars shows the raw `{free_shipping_left}`
  token. The demo puts that bar last so it stays out of the crop.
