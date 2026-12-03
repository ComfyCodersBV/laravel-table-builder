# Claude instructions

## Keep the Rust port in step

This package has a Laravel Rust port: `laravel-table-builder-rust` (crate `tranquil-tools-table-builder`), in `/var/www/packages/laravel-table-builder-rust`.

- Every change here gets the same change in the Rust port, as a follow-up merge request in that repository. Its parity fixture is regenerated against the new version of this package and must show 0 differences.
- Name that follow-up merge request in the plan of the change, before building.
- When Laravel Rust cannot support the change yet, document the difference in the README of the Rust port instead of leaving it out silently.
