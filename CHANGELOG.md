# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0] - 2026-11-26

### Added
- Content scan of product image labels, product and category descriptions, CMS pages and blocks for 12 WCAG
  problems (alt text, link and button names, generic link text, heading order, iframe titles, table headers,
  form labels, autoplaying media), with edit links and CSV export.
- axe-core 4.14.0 page scans started from the admin with a signed, one-hour link; axe-core never loads for
  shoppers. Results with "How to fix" links in the report.
- Fill empty product image labels with the product name (existing labels unchanged).
- Draft accessibility statement CMS page (created disabled) from the settings.
- Weekly cron scan and `bin/magento meetmage:a11y:scan --fail-on=<impact>`.
