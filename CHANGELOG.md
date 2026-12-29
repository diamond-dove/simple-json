# Changelog

All notable changes to `simple-json` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- `composer benchmark` measures reading and writing speed and peak memory. A GitHub Actions workflow runs it on every pull request that touches the code and compares the result with the base branch.

## [3.0.0] - 2026-12-29

### Added
- `SimpleJsonReader::at()` reads the records under a key, for JSON such as `{"data": [...]}`. Dots go deeper: `at('response.items')`. Without it, an object at the root is still read as a single record.

### Changed
- **Breaking:** reading throws an `InvalidJsonException` while iterating when the input is not valid JSON, is cut short, or has values other than objects in the list (such as `[1,2,3]`). Before, these gave an empty collection, `null` records or missing records, without any error. An empty file still gives an empty collection.

### Upgrading from 2.x
- If you read files that may be invalid, catch `DiamondDove\SimpleJson\Exceptions\InvalidJsonException` around the iteration.
- If you skipped `null` records by hand, you no longer need to: a broken record stops the reading with an error.
- Lists that mix objects with other values are no longer accepted.

## [2.0.5] - 2026-12-29

Includes the changes of versions 2.0.2 to 2.0.4.

### Added
- In-memory JSON toolkit (Phase 4, optional adapters): `Json::validateSchema()` / `Json::matchesSchema()` validate a document against a JSON Schema by wrapping the **optional** `opis/json-schema` package (remote `$ref`s are not fetched — no SSRF; results expose human-readable errors), and `Json::mapTo(string $json, string $signature)` performs advanced typed mapping (`list<string>`, `int<0,100>`, shaped arrays, …) via the **optional** `cuyz/valinor` package. Both are advertised through `composer suggest` and never become hard dependencies; absence raises `MissingDependencyException`.
- In-memory JSON toolkit (Phase 4, optional adapters): `Json::query(string $json, string $jsonPath): array` runs full JSONPath expressions (recursive descent, wildcards, slices, filters) by wrapping the **optional** `softcreatr/jsonpath` package — advertised via `composer suggest`, never a hard dependency. If the package is absent, a `MissingDependencyException` (implementing the `JsonException` marker) explains what to install; invalid expressions raise `JsonQueryException`. The toolkit core remains dependency-free.
- In-memory JSON toolkit (Phase 3): `Json::map(array|string $source, string $className): object` — a magic-less, dependency-free constructor-promotion hydrator that maps a JSON string or a decoded array (e.g. a streamed row) onto a typed DTO. Supports nested DTOs, PHP 8.1 backed enums, and lists of DTOs via a `#[ListOf(Type::class)]` attribute, with strict types (no coercion) and a generic `@return T` for static-analysis inference. Mapping failures (type mismatch, missing required parameter, invalid enum, throwing constructor) raise `JsonMappingException` (implements the `JsonException` marker). No `cuyz/valinor` or other mapping dependency.
- In-memory JSON toolkit (Phase 2): `Json::validate(string $json, array $rules): ValidationResult` — a dependency-free, in-house rule engine with Laravel-style pipe/array rule strings (`required`, `nullable`, `string`, `int`, `numeric`, `bool`, `array`, `email`, `min`, `max`, `between`, `in`, `regex`), strict type semantics (no coercion, consistent with Phase 1), dot-notation field addressing, and human-readable per-field errors. `ValidationResult` exposes `passes()`/`fails()`/`errors()`/`validated()` (the last throws `JsonValidationException` on failure). No `illuminate/validation` dependency.
- In-memory JSON toolkit (Phase 1): a static `Json` facade with `Json::parse()` (throws `InvalidJsonException` on malformed JSON) and `Json::tryParse()` (returns `null`), returning an immutable `JsonAccessor` with case-sensitive dot-notation `path()`, `isPresent()`, and strict / `*Or($default)` / `*OrNull()` typed terminals (`string`, `int`, `float`, `bool`, `array`) with no silent coercion. Zero new dependencies.
- `SimpleJsonReader::createFromString()` and `SimpleJsonReader::createFromResource()` for reading a JSON collection from an in-memory string or an already-open stream, in addition to a file path.
- GitHub Actions workflows for tests (lowest/highest dependencies) and code quality (PHPStan + PHP CS Fixer).
- PHPStan (level 6) and PHP CS Fixer configuration, plus `composer analyse` / `composer format` scripts.
- Issue and pull request templates.

### Fixed
- The reader returns the records of every nested list. `[[{"a":1}],[{"a":2}]]`, which is what two `push()` calls with lists produce, used to give only the first record.
- Reading time no longer grows with the square of the record size: large records are not scanned again on every chunk.
- `SimpleJsonWriter::push()` throws a `JsonEncodingException` when a record cannot be encoded (e.g. invalid UTF-8) instead of silently leaving a broken file. The record is skipped, and the file stays valid.
- `SimpleJsonDB` keeps the case of the path, so it can open files and folders with uppercase letters on case-sensitive filesystems. `SimpleJsonReader::getFile()` and `SimpleJsonWriter::$file` now return the file name with its original case.
- The first writing example in the README produced a nested array (`[[...]]`).
- Multibyte characters (accents, `ñ`, emojis) that fall on the boundary between two read chunks are no longer replaced with `?`.
- Collecting records from input larger than one read chunk (`all()`, `collect()`, `chunk()`, ...) no longer loses records: every record now has a unique, sequential key.
- The streaming parser now tracks string context, so structural characters (`{`, `}`, `[`, `]`, `"`) inside string values no longer corrupt parsing of otherwise valid JSON.

### Changed
- The reader is several times faster on large files, with the same API. It now reads 64 KB at a time instead of 8 KB.
- Dropped the unused `jajo/jsondb` dependency and moved `spatie/temporary-directory` to `require-dev`.
- Widened `illuminate/support` support to `^12.0 || ^13.0`.
- Added explicit type declarations throughout the source for full PHPStan compliance.

## [2.0.1] - 2026-06-02

### Fixed
- Reader no longer silently drops the trailing items of files large enough to span multiple read chunks.
- `JsonWriter::push()` returns `false` when the underlying write fails instead of always returning `true`.

## [2.0.0] - 2025-06-24

- Full generator-based reading and writing behind the scenes.

## [1.0.2] - 2022-12-14

- New version using generators behind the scenes.

## [1.0.1] - 2022-12-09

- Support for PHP 8.2 and added generator support.

## [1.0.0] - 2022-02-12

- Initial release.

[Unreleased]: https://github.com/diamond-dove/simple-json/compare/v3.0.0...HEAD
[3.0.0]: https://github.com/diamond-dove/simple-json/compare/v2.0.5...v3.0.0
[2.0.5]: https://github.com/diamond-dove/simple-json/compare/v2.0.1...v2.0.5
[2.0.1]: https://github.com/diamond-dove/simple-json/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/diamond-dove/simple-json/compare/v1.0.2...v2.0.0
[1.0.2]: https://github.com/diamond-dove/simple-json/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/diamond-dove/simple-json/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/diamond-dove/simple-json/releases/tag/v1.0.0
