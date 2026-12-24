# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed
- Security: `SECURITY.md` (1.x supported, private reporting through GitHub), Dependabot updates for the Composer
  dependencies and the GitHub Actions, and a `composer audit` step in CI. The actions are pinned to commit hashes, with
  `actions/checkout` 7 instead of 4.

## [1.5.0] - 2026-12-13

### Added
- `Path::join(...$segments)`: appends path or string segments with a single separator between them, without
  accessing the filesystem (`Path::of('/a/')->join('b', '/c.txt')` gives `/a/b/c.txt`); `.` and `..` are kept
- `Path::withExtension($extension)`: replaces, adds or (with `''`) removes the last extension
  (`/a/report.txt` with `md` gives `/a/report.md`); throws an `InvalidArgumentException` when the path has no
  file name or the extension contains a separator

## [1.4.0] - 2026-12-13

### Added
- `Path::isAbsolute()` and `Path::isRelative()`, following the rules of the host operating system: on Windows,
  only a drive letter followed by a separator (`C:\a`) or a UNC path is absolute, not `\a` nor `C:a`
- `Path::relativeTo($base)`: the path relative to a base path or string, computed without accessing the filesystem
  (`/a/b/c` relative to `/a/d` gives `../b/c`); throws an `InvalidArgumentException` when no relative path leads
  from the base to the path (absolute and relative, different drives, base going further up)

### Changed
- Internal: `normalize()` now shares its path parsing with `isAbsolute()` and `relativeTo()`

## [1.3.0] - 2026-12-13

### Added
- `Path::normalize()`: resolves `.`, `..` and repeated or trailing separators without accessing the filesystem
  (`/a/./b/../c//d` gives `/a/c/d`). It follows the rules of the host operating system, like `dirname()`: on
  Windows, `/` and `\` are separators, drive letters and UNC paths are kept as a prefix, and the result uses `\`.

## [1.2.0] - 2026-12-13

### Added
- Named constructors `Path::of($path)`, `Path::cwd()` and `Path::tempDir()`, each with the optional
  `$exceptionOnError` argument of the constructor; `Path::cwd()` throws a `RuntimeException` when the current
  working directory cannot be determined
- GitHub Actions workflow: PHPUnit on PHP 8.1 to 8.5 (plus lowest dependencies on PHP 8.1), PHPStan and PHP CS Fixer
- PHPStan (level max) as a development dependency, with a `composer phpstan` script; type annotations added so that
  the analysis passes
- `phpunit.xml.dist` (versioned, no longer ignored): fails on warnings and risky tests; `composer test` uses it
- `.gitattributes`: tests, CI and tooling files are no longer shipped in the Composer package

### Changed
- Removed the `version` field from `composer.json`: Packagist takes the version from the Git tags
- Tests rewritten to one `test<Method>` per public method, each with its `data<Method>` data provider; the
  exception mode and missing paths are now data provider cases, and symbolic links are covered
  (skipped where they cannot be created)
- Documented, in the README and the `Path` class docblock, that path parsing (`dirname()`,
  `basename()`, `filename()`, `extension()`, `parent()`) follows the rules of the host
  operating system: `\`, drive letters and UNC paths are only recognised on Windows.

### Fixed
- Unbalanced code fence in the installation section of the README

## [1.1.1] - 2026-12-12

### Fixed
- `PathPermissions::symbolic()` no longer ignores the setuid, setgid and sticky bits: like
  `ls -l`, it now shows them as `s`/`S` and `t`/`T` in place of the execute character
  (`1777` gives `rwxrwxrwt` instead of `rwxrwxrwx`).

## [1.1.0] - 2026-12-12

### Added
- `Path::extension()` accepts an optional `$lowercase` argument (default `true`, unchanged
  behaviour): `extension(false)` returns the extension in its original case
  (`File.TXT` gives `TXT`).

### Fixed
- `PathPermissionsTest::testOwnerAndGroup()` no longer fails when the tests run as root
  (Docker, CI) or on Windows, where owner and group IDs are `0`: it now compares them with
  the real values from `fileowner()` and `filegroup()`.

## [1.0.5] - 2026-12-12

### Fixed
- `Path::filename()` and `Path::extension()` no longer treat the leading dot of a hidden file
  as the start of an extension: `.bashrc` now gives the filename `.bashrc` and no extension
  (previously `''` and `bashrc`), and `..` gives the filename `..` (previously `.`).

## [1.0.4] - 2026-12-12

### Fixed
- `Path::size()` no longer returns a size for a directory or any other path that is not
  a regular file (e.g. `4096` for a directory), as documented: it now returns `null`,
  or throws a `RuntimeException` in exception mode.

## [1.0.3] - 2026-12-12

### Fixed
- `Path::absolutePath()` no longer returns the current working directory for an empty path
  (`realpath('')` resolves to it): it now returns `null`, or throws a `RuntimeException`
  in exception mode.

## [1.0.2] - 2026-12-12

### Fixed
- `Path::absolutePath()` no longer throws a `ValueError` when the path contains a null byte:
  it now returns `null`, or throws a `RuntimeException` in exception mode. Any filesystem call
  raising a `ValueError` for an invalid argument is now handled the same way.

## [1.0.1] - 2026-12-12

### Fixed
- `Path::absolutePath()` no longer throws a `TypeError` in exception mode when the path
  does not exist: `realpath()` fails without emitting a warning, so its `false` return value
  was passed through. Filesystem calls that fail by returning `false` now throw a
  `RuntimeException` in exception mode.

## [1.0.0]

### Added
- Initial release: `Path`, `PathPermissions` and `PathTimes`, with optional exception mode.
