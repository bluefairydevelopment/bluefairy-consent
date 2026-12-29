# BlueFairy Consent

Free cookie-consent plugin (Jira WPMAP-143). See readme.txt and FEATURES.md.

- Unit tests: `composer test` (stubs, no WordPress).
- Static analysis: `composer phpstan`, `composer phpcs`.
- Every method covered: `php bin/method-coverage.php` (needs pcov).
- After any change in `assets/`: `bash bin/build-assets.sh` (needs node and npm), and commit the `.min` files with it. `--check` says whether they are up to date.
- Browser E2E: `tests/e2e/` (Playwright), run on the AWS test rig.
