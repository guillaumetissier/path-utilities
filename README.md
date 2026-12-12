Simple PHP utility classes for handling filesystem paths, permissions, and timestamps.

---

## Installation

Install via Composer:

```bash
composer require guillaumetissier/path-utilities
```

---

## Usage

```php
use Guillaumetissier\PathUtilities\Path;

$path = new Path('/path/to/file.txt');

// Named constructors
$path = Path::of('/path/to/file.txt'); // same as new Path(...)
$cwd  = Path::cwd();                   // current working directory
$tmp  = Path::tempDir();               // system temporary directory

// Basic information
echo $path->basename();  // file.txt
echo $path->extension(); // txt (lowercased; extension(false) keeps the original case)
echo $path->dirname();   // /path/to

// Parent directory
$parent = $path->parent();

// Lexical normalisation (no filesystem access)
echo Path::of('/path/./to/../file.txt')->normalize(); // /path/file.txt

// Absolute or relative, and relative path between two paths (no filesystem access)
var_dump($path->isAbsolute());                     // bool(true)
var_dump($path->isRelative());                     // bool(false)
echo Path::of('/a/b/c')->relativeTo('/a/d');       // ../b/c

// Building paths (no filesystem access)
echo Path::of('/var/www/')->join('site', 'index.php'); // /var/www/site/index.php
echo $path->withExtension('md');                       // /path/to/file.md
echo $path->withExtension('');                         // /path/to/file

// Check existence and type
if ($path->exists() && $path->isFile()) {
    echo "File exists!";
}

// File size
echo $path->size(); // in bytes

// Permissions
$permissions = $path->permissions();
echo $permissions->octal();     // e.g., 0644
echo $permissions->symbolic();  // e.g., rw-r--r--

// File times
$times = $path->times();
echo $times->modification()->format('Y-m-d H:i:s');
```

---

## Features

* Named constructors (`Path::of`, `Path::cwd`, `Path::tempDir`)
* Path utilities (`basename`, `dirname`, `filename`, `extension`, `parent`, `normalize`, `isAbsolute`, `isRelative`, `relativeTo`, `join`, `withExtension`)
* File existence and type checks (`isFile`, `isDir`, `isLink`)
* File size
* Permissions handling via `PathPermissions`
* File timestamps via `PathTimes`
* Optional exception mode for filesystem warnings

---

## Path parsing and the operating system

`dirname()`, `basename()`, `filename()`, `extension()` and `parent()` work on the path
string only, with PHP's own `dirname()` and `pathinfo()`. They follow the rules of the
operating system PHP runs on:

* On Windows, both `/` and `\` are separators, and drive letters (`C:\`) and UNC paths
  (`\\server\share`) are recognised.
* On Linux and macOS, only `/` is a separator: `\` is a legal character in a file name.

The same Windows-style path is therefore parsed differently depending on the host:

```php
$path = new Path('C:\dir\file.txt');

// On Windows
echo $path->dirname();  // C:\dir
echo $path->basename(); // file.txt

// On Linux or macOS
echo $path->dirname();  // .
echo $path->basename(); // C:\dir\file.txt
```

These methods do not normalise the path either (`.`, `..`, repeated separators):
use `normalize()` to resolve them without accessing the filesystem, following the same
operating system rules, or `absolutePath()` to resolve an existing path (symbolic links included).

```php
echo Path::of('/a/./b/../c//d/')->normalize(); // /a/c/d
echo Path::of('a/../../b')->normalize();       // ../b
echo Path::of('/..')->normalize();             // /
```

---

## Requirements

* PHP 8.1 or higher
* Composer

---

## Development

Install development dependencies:

```bash
composer install
```

Run tests:

```bash
composer test
```

Fix coding style:

```bash
composer cs
```

---

## License

MIT License
