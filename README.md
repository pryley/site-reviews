# Site Reviews

![Site Reviews banner](+/assets/banner-1544x500.png)


[![CI](https://github.com/pryley/site-reviews/actions/workflows/ci.yml/badge.svg)](https://github.com/pryley/site-reviews/actions/workflows/ci.yml)
[![Codecov](https://codecov.io/github/pryley/site-reviews/graph/badge.svg?token=uVOseBhFnJ)](https://codecov.io/github/pryley/site-reviews)
[![License](https://img.shields.io/badge/license-GPLv3-brightgreen.svg)](https://github.com/pryley/site-reviews/blob/main/LICENSE)

Site Reviews is the best free reviews plugin. It integrates with WooCommerce and SureCart and works just like reviews on Amazon, Tripadvisor, and Yelp.

### Minimum plugin requirements

- PHP 8.1.2
- WordPress 7.1

### Building

The source of the scripts, styles, blocks and Divi elements is in `+/` and the built files are in `assets/`. Run `npm install` once first, and commit the built files with their source.

| Command | What it builds |
|---|---|
| `make build` | The assets, then the language files |
| `make build:all` | The blocks, the Divi elements and the assets, then the language files |
| `make build:assets` | The scripts and styles |
| `make build:blocks` | The blocks |
| `make build:divi` | The Divi elements |
| `make build:i18n` | The language files, from the PHP files and the built scripts. It needs the test site (`make test:install`). |
| `make watch` | The assets again each time a source file changes |

### Testing

The tests need Docker and Node and run in wp-env. Run `make test:install` once first: it starts the test site and installs the Composer dependencies in it.

| Command | What it runs |
|---|---|
| `make test` | The script tests, then the Unit, Integration, ThirdParty and Import suites |
| `make test:file FILE=…` | One test file |
| `make test:multisite` | The multisite suite, on a test site of its own |
| `make test:woocommerce` | The WooCommerce suite, on a test site with the latest WooCommerce |
| `make test:all` | `make test`, then the multisite and WooCommerce suites |
| `make test:browser` | The admin screens in Chromium and WebKit |
| `make test:builders` | The real Avada, Breakdance, Bricks, Divi, Elementor Pro, Flatsome and WPBakery, each unpacked from its zip in `tests/bin/zips/`, and Elementor from wordpress.org. A builder with a missing zip is skipped. |
| `make analyse` | PHPStan |
| `make lint` | ESLint on the scripts |
| `make compat` | The PHP and WordPress compatibility checks |
| `make check:woocommerce` | A search of the latest WooCommerce for the hooks, classes and files the integration uses |
| `make check:all` | Every row above except `make test:file` |

`tests/pest/README.md` and `tests/browser/README.md` describe the suites.

### Releasing a new version

Run these in order from the `develop` branch. `make help` lists every target.

1. `make env:update` moves the three test sites to the latest WordPress and the WooCommerce test site to the latest WooCommerce. Commit the three `.wp-env.json` files it changes.
2. `make stubs:update` regenerates the third-party stubs from the latest release of each plugin. Commit the stubs it changes.
3. `make check:all` runs every check and stops at the first one that fails: PHPStan, every test suite, the PHP and WordPress compatibility checks, the script lint, the browser suite, the builders suite and the WooCommerce check.
4. `make bump` sets the new version. It makes a patch release by default; use `TYPE=minor` or `TYPE=major` for another kind and `DRY=1` to preview the change.
5. `make build:all` builds the blocks, the Divi elements and the assets, then the language files. Run it after the bump, because the language files hold the version. Commit what it changes.
6. `make release` deploys the `main` branch to WordPress.org and tags it, so `main` has to hold the release and be pushed first. It stops if anything is uncommitted or if the plugin's version differs from the Stable tag in `readme.txt`, then asks you to confirm a checklist.
