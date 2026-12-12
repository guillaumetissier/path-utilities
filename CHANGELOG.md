# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-12-12

### Fixed
- `Path::absolutePath()` no longer throws a `TypeError` in exception mode when the path
  does not exist: `realpath()` fails without emitting a warning, so its `false` return value
  was passed through. Filesystem calls that fail by returning `false` now throw a
  `RuntimeException` in exception mode.

## [1.0.0]

### Added
- Initial release: `Path`, `PathPermissions` and `PathTimes`, with optional exception mode.
