# Block and Elementor widget tests

The names and values the gallery block and the Elementor widget store are in people's pages for
good. Two things guard them:

- `bin/embed-names.json` lists every name and value. `bin/check-release.sh` compares it with the
  code (`php bin/check-embed-names.php`): a missing one fails the release. After adding a new one,
  run `php bin/check-embed-names.php --update`.
- `fixtures/<version>/` holds pages saved by that version. **Never edit a fixture.** `embeds.php`
  proves that each of them still shows what its shortcode in `shortcodes.json` shows. A release that
  adds options adds a folder with its own version.

Run on the throwaway site of the Pro add-on's `tests/compat-matrix/` (never a site with real cases):

    php tests/embeds/embeds.php            # with whatever is active there
    MBA_TEST_FREE_ALONE=1 php tests/embeds/embeds.php

`elementor-stub.php` stands in for Elementor. Before a release, run the add-on's
`tests/review-2026-12/pro-170-job17-elementor.mjs` as well: it takes these fixtures through the real
plugin (saving, drawing, its cache, its editor).
