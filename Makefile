MODULE_NAME := drsoftfrkitbuilder
VERSION := 0.1.0
COMPOSER ?= composer
PHP ?= php
NPM ?= npm
ZIP ?= zip
ARCHIVE := $(CURDIR)/dist/$(MODULE_NAME)-$(VERSION).zip

.PHONY: assets build check clean test test-database package

# Back office assets: Vite writes views/js, views/css and views/.vite/manifest.json.
# _dev/package-lock.json is tracked: `npm ci` installs exactly the locked versions. The first run,
# before the lock file exists, creates it with `npm install`.
# File names hold a hash and Vite does not empty views/ (it holds tracked index.php files): the files
# of the previous builds are deleted here, or the archive would ship them.
assets:
	cd _dev && if [ -f package-lock.json ]; then $(NPM) ci; else $(NPM) install; fi && $(NPM) test
	find views/js views/css views/img views/.vite -type f ! -name index.php -delete
	cd _dev && $(NPM) run build

# `install` (not `dump-autoload`) also writes Composer's InstalledVersions class, which the
# generated classmap references. Generated directories get the same listing guard as sources.
build:
	$(COMPOSER) install --no-dev --classmap-authoritative --no-interaction --no-scripts --no-progress
	for dir in vendor vendor/composer; do cp index.php "$$dir/index.php"; done

check:
	find . -name '*.php' -not -path './vendor/*' -not -path './_dev/node_modules/*' -not -path './dist/*' -print0 | xargs -0 -n 1 $(PHP) -l
	$(PHP) -r 'foreach (glob("translations/*/*.xlf") as $$file) { if (!simplexml_load_file($$file)) { exit(1); } }'
	@missing=$$(find . -type d -not -path './.git*' -not -path '*/.claude*' -not -path './_dev*' -not -path './vendor*' -not -path './dist*' -not -path './docs*' -not -path './tests*' -not -path '.' -exec test ! -f '{}/index.php' ';' -print); \
		test -z "$$missing" || { echo "Directories without index.php:" >&2; echo "$$missing" >&2; exit 1; }

test: build check
	$(PHP) tests/php/run.php

# Repositories on SQLite, with the Doctrine DBAL of a PrestaShop shop.
test-database: build
	$(PHP) tests/php/database.php "$(SHOP)"

package: test
	grep -qF "\$$this->version = '$(VERSION)';" "$(MODULE_NAME).php" \
		|| { echo "VERSION $(VERSION) differs from the module version." >&2; exit 1; }
	test -f vendor/autoload.php && test -f vendor/composer/InstalledVersions.php
	test -f views/.vite/manifest.json || { echo "Run make assets first." >&2; exit 1; }
	test -f .htaccess && test -f views/.htaccess
	test -z "$$(find config src views translations vendor -type l -print -quit)"
	test ! -L "$(MODULE_NAME).php" && test ! -L README.md && test ! -L LICENSE && test ! -L index.php && test ! -L logo.png
	mkdir -p dist
	rm -f "$(ARCHIVE)"
	cd .. && $(ZIP) -rqX "$(ARCHIVE)" \
		"$(MODULE_NAME)/$(MODULE_NAME).php" "$(MODULE_NAME)/index.php" "$(MODULE_NAME)/logo.png" \
		"$(MODULE_NAME)/README.md" "$(MODULE_NAME)/LICENSE" "$(MODULE_NAME)/.htaccess" \
		"$(MODULE_NAME)/config" "$(MODULE_NAME)/src" "$(MODULE_NAME)/views" "$(MODULE_NAME)/translations" "$(MODULE_NAME)/vendor" \
		-i "$(MODULE_NAME)/$(MODULE_NAME).php" \
		   "$(MODULE_NAME)/index.php" \
		   "$(MODULE_NAME)/logo.png" \
		   "$(MODULE_NAME)/README.md" \
		   "$(MODULE_NAME)/LICENSE" \
		   "$(MODULE_NAME)/.htaccess" \
		   "$(MODULE_NAME)/views/.htaccess" \
		   "$(MODULE_NAME)/config/*.yml" \
		   "$(MODULE_NAME)/config/*.php" \
		   "$(MODULE_NAME)/src/*.php" \
		   "$(MODULE_NAME)/src/*.twig" \
		   "$(MODULE_NAME)/src/*.sql" \
		   "$(MODULE_NAME)/views/*.js" \
		   "$(MODULE_NAME)/views/*.css" \
		   "$(MODULE_NAME)/views/*.json" \
		   "$(MODULE_NAME)/views/*.php" \
		   "$(MODULE_NAME)/views/img/*" \
		   "$(MODULE_NAME)/translations/*.xlf" \
		   "$(MODULE_NAME)/translations/*.php" \
		   "$(MODULE_NAME)/vendor/*.php" \
		   "$(MODULE_NAME)/vendor/composer/LICENSE" \
		-x "*/.git*" "*/.DS_Store"
	@echo "Archive created: $(ARCHIVE)"

clean:
	rm -rf dist
