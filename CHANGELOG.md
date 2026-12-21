# Changelog

All notable changes to `lodgekit` will be documented in this file.

## Unreleased

- Package skeleton.
- `lodgekit:install` stops before publishing when the host already has a table Lodgekit would create (or a migration file with the same name), naming the tables, and reports which files it published and which it skipped.
- List pages read the property once per request instead of once per row or money cell (ADR-0005).
