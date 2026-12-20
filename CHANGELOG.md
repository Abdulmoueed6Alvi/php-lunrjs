# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-20

### Added

- `Lunr::build()` and `Builder`, a port of lunr.js 2.3.9: ref and fields, field and document boosts,
  extractors, `b()` and `k1()`, metadata whitelist (positions), plugins with `use()`.
- The lunr.js pipeline: tokenizer, trimmer, English stop words and the Porter stemmer, plus custom pipeline
  functions registered with `Pipeline::registerFunction()`.
- `Index::search()` with lunr's query syntax (`+required`, `-prohibited`, `field:term`, `term*`, `term~1`,
  `term^10`) and `Index::query()` for building queries in code.
- `Index::toJson()` writes the same JSON text as `JSON.stringify(idx)` in lunr.js, and `Index::load()` reads
  indexes saved by lunr.js.
- Tests that build random indexes and run random queries in lunr.js with Node.js and compare the index JSON
  byte for byte and the results, scores and match metadata.

[0.1.0]: https://github.com/Abdulmoueed6Alvi/php-lunrjs/releases/tag/v0.1.0
