# Site Reviews

![Site Reviews banner](+/assets/banner-1544x500.png)


[![CI](https://github.com/pryley/site-reviews/actions/workflows/ci.yml/badge.svg)](https://github.com/pryley/site-reviews/actions/workflows/ci.yml)
[![Codecov](https://codecov.io/github/pryley/site-reviews/graph/badge.svg?token=uVOseBhFnJ)](https://codecov.io/github/pryley/site-reviews)
[![License](https://img.shields.io/badge/license-GPLv3-brightgreen.svg)](https://github.com/pryley/site-reviews/blob/main/LICENSE)

Site Reviews is the best free reviews plugin. It integrates with WooCommerce and SureCart and works just like reviews on Amazon, Tripadvisor, and Yelp.

### Minimum plugin requirements

- PHP 8.1.2
- WordPress 7.1

### Releasing a new version

Run these in order from the `develop` branch. `make help` lists every target.

1. `make env:update` moves the three test sites to the latest WordPress and the WooCommerce test site to the latest WooCommerce. Commit the three `.wp-env.json` files it changes.
2. `make stubs:update` regenerates the third-party stubs from the latest release of each plugin. Commit the stubs it changes.
3. `make check:all` runs every check and stops at the first one that fails: PHPStan, every test suite, the PHP and WordPress compatibility checks, the script lint, the browser suite and the WooCommerce check.
4. `make bump` sets the new version. It makes a patch release by default; use `TYPE=minor` or `TYPE=major` for another kind and `DRY=1` to preview the change.
5. `make build:all` builds the language files, the blocks, the Divi elements and the assets. Run it after the bump, because the language files hold the version. Commit what it changes.
6. `make release` deploys the `main` branch to WordPress.org and tags it, so `main` has to hold the release and be pushed first. It stops if anything is uncommitted or if the plugin's version differs from the Stable tag in `readme.txt`, then asks you to confirm a checklist.
