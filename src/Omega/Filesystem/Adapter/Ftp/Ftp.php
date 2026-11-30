<?php

/**
 * Part of Omega - Filesystem Package.
 * php version 8.3
 *
 * @link        https://omegamvc.github.io
 * @author      Adriano Giovannini <agisoftt@gmail.com>
 * @copyright   Copyright (c) 2024 - 2025 Adriano Giovannini (https://omegamvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version     1.0.0
 */

declare(strict_types=1);

namespace Omega\Filesystem\Adapter\Ftp;

use RuntimeException;
use FTP\Connection;
use Omega\Filesystem\Adapter\FilesystemAdapterInterface;
use Omega\Filesystem\Contracts\FileFactoryInterface;
use Omega\Filesystem\Contracts\ListKeysAwareInterface;
use Omega\Filesystem\Contracts\SizeCalculatorInterface;
use Omega\Filesystem\File;
use Omega\Filesystem\Filesystem;
use Omega\Filesystem\Util\Path;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_values;
use function array_walk;
use function basename;
use function count;
use function extension_loaded;
use function fopen;
use function ftp_chdir;
use function ftp_connect;
use function ftp_delete;
use function ftp_fget;
use function ftp_login;
use function ftp_mdtm;
use function ftp_mkdir;
use function ftp_pasv;
use function ftp_raw;
use function ftp_rawlist;
use function ftp_rename;
use function ftp_rmdir;
use function ftp_size;
use function ftp_ssl_connect;
use function ftp_fput;
use function function_exists;
use function fwrite;
use function in_array;
use function is_string;
use function ltrim;
use function preg_grep;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function preg_split;
use function rewind;
use function rtrim;
use function sprintf;
use function strtotime;
use function strrpos;
use function stream_get_contents;
use function str_starts_with;
use function trim;

/**
 * Ftp Adapter Class.
 *
 * This class implements the `FilesystemAdapterInterface`, `FileFactoryInterface`,
 * `ListKeysAwareInterface`, and `SizeCalculatorInterface` to provide an FTP
 * filesystem adapter. It enables operations such as connecting to an FTP server,
 * listing directories, retrieving file sizes, and managing file paths on the server.
 *
 * This adapter supports features such as passive mode, SSL connections, and UTF-8
 * encoding. It allows for creating directories on the remote server if needed and
 * handles the necessary configuration parameters for establishing the FTP connection.
 *
 * @phpstan-type FileData array{name: string, path: string, time: int|false, size: int}
 * @phpstan-type ParsedItem array{perms: string, num: string, size: string, time: int|false, name: string}
 * @phpstan-type KeyBag array{keys: array<string>, dirs: array<string>}
 *
 * @category    Omega
 * @package     Filesystem
 * @subpackage  Adapter\Ftp
 * @link        https://omegamvc.github.io
 * @author      Adriano Giovannini <agisoftt@gmail.com>
 * @copyright   Copyright (c) 2024 - 2025 Adriano Giovannini (https://omegamvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version     1.0.0
 */
class Ftp implements
    FilesystemAdapterInterface,
    FileFactoryInterface,
    ListKeysAwareInterface,
    SizeCalculatorInterface
{
    /**
     * The FTP connection resource.
     *
     * @var Connection|null Holds the FTP connection resource.
     */
    protected ?Connection $connection = null;

    /**
     * The hostnemae of FTP server.
     *
     * @var string Holds the hostname of the FTP server.
     */
    protected string $host;

    /**
     * The username fot the FTP authentication.
     *
     * @var string Holds the username for FTP authentication.
     */
    protected string $username;

    /**
     * The password for FTP authentication.
     *
     * @var string Holds the password for FTP authentication.
     */
    protected string $password;

    /**
     * The port number for the FTP connection.
     *
     * @var int Holds the port number for the FTP connection (`default: 21`).
     */
    protected int $port;

    /**
     * Indicates whether to use passive mode for the FTP connection.
     *
     * @var bool Indicates whether to use passive mode for the FTP connection.
     */
    protected bool $passive;

    /**
     * Indicates whether to create directories if they do not exist.
     *
     * @var bool Indicates whether to create directories if they do not exist.
     */
    protected bool $create;

    /**
     * The mode for file transfers.
     *
     * @var \FTP_ASCII|\FTP_BINARY Holds the mode for file transfers (`default: FTP_BINARY`).
     */
    protected int $mode;

    /**
     * Indicates whether to use SSL for the FTP connection.
     *
     * @var bool Indicates whether to use SSL for the FTP connection.
     */
    protected bool $ssl;

    /**
     * The timeout in seconds for the FTP connection.
     *
     * @var int Holds the timeout in seconds for the FTP connection (`default: 90`).
     */
    protected int $timeout;

    /**
     * Indicates whether to enable UTF-8 encoding for file names.
     *
     * @var bool Indicates whether to enable UTF-8 encoding for file names.
     */
    protected bool $utf8;

    /**
     * The default directory on the FTP server.
     *
     * @var string Holds the default directory on the FTP server.
     */
    protected string $directory;

    /**
     * Stores the file metadata.
     *
     * @var array<string, FileData>
     */
    protected array $fileData = [];

    /**
     * Ftp constructor.
     *
     * Initializes the FTP adapter with the specified configuration options.
     *
     * @param array{host?: string, username?: string,
     *     password?: string, port?: int, passive?: bool,
     *     create?: bool, mode?: \FTP_ASCII|\FTP_BINARY,
     *     ssl?: bool, timeout?: int, utf8?: bool,
     *     directory?: string} $config
     *     Configuration options for the FTP connection.
     *
     * @throws RuntimeException if the FTP extension is not loaded.
     */
    public function __construct(array $config)
    {
        if (!$this->isFtpExtensionLoaded()) {
            throw new RuntimeException(
                'Unable to use Omega\Filesystem\Adapter\Ftp as the FTP extension is not available.'
            );
        }

        $this->host      = $config['host']      ?? 'localhost';
        $this->username  = $config['username']  ?? 'anonymous';
        $this->password  = $config['password']  ?? '';
        $this->port      = $config['port']      ?? 21;
        $this->passive   = $config['passive']   ?? false;
        $this->create    = $config['create']    ?? false;
        $this->mode      = $config['mode']      ?? FTP_BINARY;
        $this->ssl       = $config['ssl']       ?? false;
        $this->timeout   = $config['timeout']   ?? 90;
        $this->utf8      = $config['utf8']      ?? false;
        $this->directory = $config['directory'] ?? '/';
    }

    /**
     * Checks whether the FTP extension is available.
     *
     * @return bool True when the FTP extension is loaded.
     */
    protected function isFtpExtensionLoaded(): bool
    {
        return extension_loaded('ftp');
    }

    /**
     * {@inheritdoc}
     */
    public function read(string $key): string|false
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $temp = fopen('php://temp', 'r+');

        if (false === $temp) {
            throw new RuntimeException('Unable to create a temporary stream for reading.');
        }

        if (!ftp_fget($this->getConnection(), $temp, $this->computePath($key), $this->mode)) {
            fclose($temp);

            return false;
        }

        rewind($temp);
        $contents = stream_get_contents($temp);
        fclose($temp);

        return $contents;
    }

    /**
     * {@inheritdoc}
     */
    public function write(string $key, string $content): int|false
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $path      = $this->computePath($key);
        $directory = Path::dirname($path);

        $this->ensureDirectoryExists($directory, true);

        $temp = fopen('php://temp', 'r+');

        if (false === $temp) {
            throw new RuntimeException('Unable to create a temporary stream for writing.');
        }

        $size = fwrite($temp, $content);
        rewind($temp);

        if (!ftp_fput($this->getConnection(), $path, $temp, $this->mode)) {
            fclose($temp);

            return false;
        }

        fclose($temp);

        return $size;
    }

    /**
     * {@inheritdoc}
     */
    public function rename(string $sourceKey, string $targetKey): bool
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $sourcePath = $this->computePath($sourceKey);
        $targetPath = $this->computePath($targetKey);

        $this->ensureDirectoryExists(Path::dirname($targetPath), true);

        return ftp_rename($this->getConnection(), $sourcePath, $targetPath);
    }

    /**
     * {@inheritdoc}
     */
    public function exists(string $key): bool
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $file  = $this->computePath($key);
        $lines = ftp_rawlist($this->getConnection(), '-al ' . Path::dirname($file));

        if (false === $lines) {
            return false;
        }

        $pattern = '{(?<!->) ' . preg_quote(basename($file)) . '( -> |$)}m';

        return $this->containsMatchingLine($lines, $pattern);
    }

    /**
     * Checks whether any listing line matches the given pattern.
     *
     * @param array<int, string> $lines   The listing lines.
     * @param string             $pattern The pattern to match.
     * @return bool True when at least one line matches.
     */
    protected function containsMatchingLine(array $lines, string $pattern): bool
    {
        return (bool) preg_grep($pattern, $lines);
    }

    /**
     * {@inheritdoc}
     */
    public function keys(): array
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $keys = $this->fetchKeys();

        return $keys['keys'];
    }

    /**
     * {@inheritdoc}
     */
    public function listKeys(string $prefix = ''): array
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $match = $this->matchPrefix($prefix);

        if (null === $match) {
            return ['keys' => [], 'dirs' => []];
        }

        $directory = rtrim($match[1], '/');

        $keys = $this->fetchKeys($directory, false);

        if ($directory === $prefix) {
            return $keys;
        }

        return [
            'keys' => $this->filterKeysByPrefix($keys['keys'], $prefix),
            'dirs' => $this->filterKeysByPrefix($keys['dirs'], $prefix),
        ];
    }

    /**
     * Matches the directory part of a key prefix.
     *
     * @param string $prefix The prefix to match.
     * @return array<int, string>|null The matches or null on failure.
     */
    protected function matchPrefix(string $prefix): ?array
    {
        return preg_match('/(.*?)[^\/]*$/', $prefix, $match) ? $match : null;
    }

    /**
     * Filters a list of keys by prefix.
     *
     * @param array<string> $keys   The keys to filter.
     * @param string        $prefix The prefix to match.
     * @return array<string> The matching keys.
     */
    protected function filterKeysByPrefix(array $keys, string $prefix): array
    {
        return array_values(
            array_filter(
                $keys,
                static fn (string $key): bool => str_starts_with($key, $prefix)
            )
        );
    }

    /**
     * {@inheritdoc}
     */
    public function mtime(string $key): int|false
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $mtime = ftp_mdtm($this->getConnection(), $this->computePath($key));

        // the server does not support this function
        if (-1 === $mtime) {
            throw new RuntimeException(
                'Server does not support ftp_mdtm function.'
            );
        }

        return $mtime;
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $key): bool
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        if ($this->isDirectory($key)) {
            return ftp_rmdir($this->getConnection(), $this->computePath($key));
        }

        return ftp_delete($this->getConnection(), $this->computePath($key));
    }

    /**
     * {@inheritdoc}
     */
    public function isDirectory(string $key): bool
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        return $this->isDir($this->computePath($key));
    }

    /**
     * Lists the contents of the specified directory.
     *
     * @param string $directory The directory to list. If empty, uses the default directory.
     * @return KeyBag An array containing 'keys' (file paths) and 'dirs' (subdirectory paths).
     * @throws RuntimeException if the directory does not exist and cannot be created.
     */
    public function listDirectory(string $directory = ''): array
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $directory = $this->normalizeDirectory($directory);

        $items = $this->parseRawlist(
            ftp_rawlist($this->getConnection(), '-al ' . $this->directory . $directory) ?: []
        );

        /** @var array<string, FileData> $fileData */
        $fileData = [];
        /** @var array<int, string> $dirs */
        $dirs = [];

        foreach ($items as $itemData) {
            [$fileData, $dirs] = $this->appendDirectoryItem($itemData, $directory, $fileData, $dirs);
        }

        $this->fileData = array_merge($fileData, $this->fileData);

        return [
            'keys' => array_keys($fileData),
            'dirs' => $dirs,
        ];
    }

    /**
     * Normalizes a directory path for a raw listing request.
     *
     * @param string $directory The directory to normalize.
     * @return string The normalized directory.
     */
    protected function normalizeDirectory(string $directory): string
    {
        return preg_replace('/^[\/]*([^\/].*)$/', '/$1', $directory) ?? '';
    }

    /**
     * Adds one parsed listing item to the collected files and directories.
     *
     * @param ParsedItem $itemData The parsed item.
     * @param string     $directory The listed directory.
     * @param array<string, FileData> $fileData The collected files.
     * @param array<int, string> $dirs The collected directories.
     * @return array{0: array<string, FileData>, 1: array<int, string>} The updated collections.
     */
    protected function appendDirectoryItem(
        array $itemData,
        string $directory,
        array $fileData,
        array $dirs
    ): array {
        if (in_array($itemData['name'], ['..', '.'], true)) {
            return [$fileData, $dirs];
        }

        $path = trim(($directory ? $directory . '/' : '') . $itemData['name'], '/');
        $item = [
            'name' => $itemData['name'],
            'path' => $path,
            'time' => $itemData['time'],
            'size' => (int) $itemData['size'],
        ];

        if (str_starts_with($itemData['perms'], '-')) {
            $fileData[$path] = $item;
        } elseif (str_starts_with($itemData['perms'], 'd')) {
            $dirs[] = $path;
        }

        return [$fileData, $dirs];
    }

    /**
     * {@inheritdoc}
     */
    public function createFile(string $key, Filesystem $filesystem): File
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        $file = new File($key, $filesystem);

        if (!array_key_exists($key, $this->fileData)) {
            $dirname   = Path::dirname($key);
            $directory = $dirname == '.' ? '' : $dirname;
            $this->listDirectory($directory);
        }

        if (isset($this->fileData[$key])) {
            $fileData = $this->fileData[$key];

            $file->setName($fileData['name']);
            $file->setSize($fileData['size']);
        }

        return $file;
    }

    /**
     * {@inheritdoc}
     */
    public function size(string $key): int
    {
        $this->ensureDirectoryExists($this->directory, $this->create);

        if (-1 === $size = ftp_size($this->getConnection(), $key)) {
            throw new RuntimeException(
                sprintf(
                    'Unable to fetch the size of "%s".',
                    $key
                )
            );
        }

        return $size;
    }

    /**
     * Ensures that the specified directory exists.
     *
     * @param string $directory The directory to check.
     * @param bool   $create    Whether to create the directory if it does not exist.
     * @return void
     * @throws RuntimeException if the directory does not exist and cannot be created.
     */
    protected function ensureDirectoryExists(string $directory, bool $create = false): void
    {
        if (!$this->isDir($directory)) {
            if (!$create) {
                throw new RuntimeException(
                    sprintf(
                        'The directory \'%s\' does not exist.',
                        $directory
                    )
                );
            }

            $this->createDirectory($directory);
        }
    }

    /**
     * Creates the specified directory on the FTP server.
     *
     * @param string $directory The directory to create.
     * @return void
     * @throws RuntimeException if the directory cannot be created.
     */
    protected function createDirectory(string $directory): void
    {
        // create parent directory if needed
        $parent = Path::dirname($directory);
        if (!$this->isDir($parent)) {
            $this->createDirectory($parent);
        }

        // create the specified directory
        $created = ftp_mkdir($this->getConnection(), $directory);
        if (false === $created) {
            throw new RuntimeException(
                sprintf(
                    'Could not create the \'%s\' directory.',
                    $directory
                )
            );
        }
    }

    /**
     * Checks if the specified path is a directory on the FTP server.
     *
     * @param string $directory The directory path to check.
     * @return bool True if the path is a directory, false otherwise.
     */
    private function isDir(string $directory): bool
    {
        if ('/' === $directory) {
            return true;
        }

        if (!@ftp_chdir($this->getConnection(), $directory)) {
            return false;
        }

        // change directory again to return in the base directory
        ftp_chdir($this->getConnection(), $this->directory);

        return true;
    }

    /**
     * Fetches all keys (file and directory paths) from the specified directory.
     *
     * @param string $directory The directory to fetch keys from.
     * @param bool   $onlyKeys  Whether to return only file keys.
     * @return KeyBag An array containing 'keys' (file paths) and 'dirs' (subdirectory paths).
     */
    private function fetchKeys(string $directory = '', bool $onlyKeys = true): array
    {
        $directory = $this->normalizeDirectory($directory);

        $lines = $this->fetchRawList($directory);

        if (false === $lines) {
            return ['keys' => [], 'dirs' => []];
        }

        [$keys, $directories] = $this->collectKeys($lines, $directory, $onlyKeys);

        return $this->appendNestedKeys($keys, $directories, $onlyKeys);
    }

    /**
     * Requests the recursive raw listing of a directory.
     *
     * @param string $directory The directory to list.
     * @return array<int, string>|false The listing lines or false on failure.
     */
    protected function fetchRawList(string $directory): array|false
    {
        return ftp_rawlist($this->getConnection(), '-alR ' . $this->directory . $directory);
    }

    /**
     * Collects keys and discovered directories from raw listing lines.
     *
     * @param array<int, string> $lines     The raw listing lines.
     * @param string             $directory The current directory.
     * @param bool               $onlyKeys  Whether to merge directories into keys.
     * @return array{0: KeyBag, 1: array<string, bool>} The collected keys and nested directories.
     */
    private function collectKeys(array $lines, string $directory, bool $onlyKeys): array
    {
        $regexDir  = '/' . preg_quote($this->directory . $directory, '/') . '\/?(.+):$/u';
        $regexItem = '/^(?:([d\-\d])\S+)\s+\S+(?:(?:\s+\S+){5})?\s+(\S+)\s+(.+?)$/';

        /** @var string|null $prevLine */
        $prevLine = null;
        /** @var array<string, bool> $directories */
        $directories = [];
        /** @var KeyBag $keys */
        $keys = ['keys' => [], 'dirs' => []];

        array_walk(
            $lines,
            function (string $line) use (
                &$directory,
                &$prevLine,
                &$keys,
                &$directories,
                $regexDir,
                $regexItem,
                $onlyKeys
            ): void {
                [$directory, $keys, $directories] = $this->appendFetchedLine(
                    $line,
                    $directory,
                    $prevLine,
                    $regexDir,
                    $regexItem,
                    $onlyKeys,
                    $keys,
                    $directories
                );
            }
        );

        if ($onlyKeys) {
            $keys = $this->mergeDirectoryKeys($keys);
        }

        return [$keys, $directories];
    }

    /**
     * Merges collected directories into the key list.
     *
     * @param KeyBag $keys The collected keys.
     * @return KeyBag The merged keys.
     */
    private function mergeDirectoryKeys(array $keys): array
    {
        return [
            'keys' => array_merge($keys['keys'], $keys['dirs']),
            'dirs' => [],
        ];
    }

    /**
     * Appends keys from nested directories.
     *
     * @param KeyBag $keys The collected keys.
     * @param array<string, bool> $directories The nested directories.
     * @param bool $onlyKeys Whether to merge directories into keys.
     * @return KeyBag The updated keys.
     */
    private function appendNestedKeys(array $keys, array $directories, bool $onlyKeys): array
    {
        foreach (array_keys($directories) as $directory) {
            $nested = $this->fetchKeys($directory, $onlyKeys);
            $keys   = $this->mergeNestedKeys($keys, $nested);
        }

        return $keys;
    }

    /**
     * Merges nested keys into the collected keys.
     *
     * @param KeyBag $keys The collected keys.
     * @param KeyBag $nested The nested keys.
     * @return KeyBag The merged keys.
     */
    private function mergeNestedKeys(array $keys, array $nested): array
    {
        $keys['keys'] = array_merge($keys['keys'], $nested['keys']);
        $keys['dirs'] = array_merge($keys['dirs'], $nested['dirs']);

        return $keys;
    }

    /**
     * Checks whether a listing line starts a new directory section.
     *
     * @param string|null $prevLine The previous listing line.
     * @param string $line The current listing line.
     * @param string $regexDir The directory header pattern.
     * @param array<string>|null $match The regex matches.
     * @return bool True when the line is a directory header.
     */
    protected function isDirectoryHeader(?string $prevLine, string $line, string $regexDir, ?array &$match): bool
    {
        if ('' !== $prevLine) {
            return false;
        }

        return 1 === preg_match($regexDir, $line, $match);
    }

    /**
     * Processes one line of a recursive raw listing.
     *
     * @param string $line The listing line.
     * @param string $directory The current directory.
     * @param string|null $prevLine The previous listing line.
     * @param string $regexDir The directory header pattern.
     * @param string $regexItem The item pattern.
     * @param bool $onlyKeys Whether to merge directories into keys.
     * @param KeyBag $keys The collected keys.
     * @param array<string, bool> $directories The discovered directories.
     * @return array{0: string, 1: KeyBag, 2: array<string, bool>} The updated state.
     */
    protected function appendFetchedLine(
        string $line,
        string $directory,
        ?string &$prevLine,
        string $regexDir,
        string $regexItem,
        bool $onlyKeys,
        array $keys,
        array $directories
    ): array {
        $match = null;

        if ($this->isDirectoryHeader($prevLine, $line, $regexDir, $match)) {
            $prevLine = $line;
            $matchedDirectory = $match[1] ?? null;
            $directory = is_string($matchedDirectory) ? $matchedDirectory : $directory;
            unset($directories[$directory]);

            if ($onlyKeys) {
                $keys = $this->mergeDirectoryKeys($keys);
            }

            return [$directory, $keys, $directories];
        }

        if (preg_match($regexItem, $line, $tokens)) {
            $name = $tokens[3];

            if ('.' === $name || '..' === $name) {
                return [$directory, $keys, $directories];
            }

            $prevLine = $line;
            $path     = ltrim($directory . '/' . $name, '/');

            if ('d' === $tokens[1] || '<dir>' === $tokens[2]) {
                $keys['dirs'][]     = $path;
                $directories[$path] = true;
            } else {
                $keys['keys'][] = $path;
            }

            return [$directory, $keys, $directories];
        }

        $prevLine = $line;

        return [$directory, $keys, $directories];
    }

    /**
     * Parses the raw listing of files and directories from the FTP server.
     *
     * @param array<int, string> $rawlist The raw list of files and directories.
     * @return array<int, ParsedItem> An array of parsed file and directory information.
     */
    private function parseRawlist(array $rawlist): array
    {
        $parsed = [];

        foreach ($rawlist as $line) {
            $parsed = $this->appendParsedLine($parsed, $line);
        }

        return $parsed;
    }

    /**
     * Parses one raw listing line into a collected item.
     *
     * @param array<int, ParsedItem> $parsed The collected items.
     * @param string $line The raw listing line.
     * @return array<int, ParsedItem> The updated items.
     */
    protected function appendParsedLine(array $parsed, string $line): array
    {
        $infos = $this->splitRawLine($line);

        if (false === $infos) {
            return $parsed;
        }

        if ($this->isLinuxListing($infos)) {
            $infos[7] = (strrpos($infos[7], ':') != 2) ? ($infos[7] . ' 00:00') : (date('Y') . ' ' . $infos[7]);

            if ('total' !== $infos[0]) {
                $parsed[] = [
                    'perms' => $infos[0],
                    'num'   => $infos[1],
                    'size'  => $infos[4],
                    'time'  => strtotime($infos[5] . ' ' . $infos[6] . '. ' . $infos[7]),
                    'name'  => $infos[8],
                ];
            }

            return $parsed;
        }

        if (count($infos) >= 4) {
            $isDir    = '<dir>' === $infos[2];
            $parsed[] = [
                'perms' => $isDir ? 'd' : '-',
                'num'   => '',
                'size'  => $isDir ? '' : $infos[2],
                'time'  => strtotime($infos[0] . ' ' . $infos[1]),
                'name'  => $infos[3],
            ];
        }

        return $parsed;
    }

    /**
     * Splits a raw listing line into its fields.
     *
     * @param string $line The raw listing line.
     * @return array<int, string>|false The fields or false on failure.
     */
    protected function splitRawLine(string $line): array|false
    {
        return preg_split("/[\s]+/", $line, 9);
    }

    /**
     * Computes the full path for the specified key.
     *
     * @param string $key The key (file name) to compute the path for.
     * @return string The computed full path.
     */
    private function computePath(string $key): string
    {
        return rtrim($this->directory, '/') . '/' . $key;
    }

    /**
     * Checks if the adapter is connected to the FTP server.
     *
     * @return bool True if connected, false otherwise.
     */
    private function isConnected(): bool
    {
        if ($this->connection instanceof Connection) {
            $pwd = @ftp_pwd($this->connection);

            return $pwd !== false;
        }

        return false;
    }

    /**
     * Retrieves the current FTP connection, establishing it if necessary.
     *
     * @return Connection The current FTP connection.
     * @throws RuntimeException if unable to establish a connection.
     */
    private function getConnection(): Connection
    {
        $this->prepareConnection();

        if (!$this->connection instanceof Connection) {
            throw new RuntimeException('Unable to establish FTP connection.');
        }

        return $this->connection;
    }

    /**
     * Establishes the connection when the adapter is not connected yet.
     *
     * @return void
     * @throws RuntimeException if the connection cannot be established.
     */
    protected function prepareConnection(): void
    {
        if (!$this->isConnected()) {
            try {
                $this->connect();
            } catch (RuntimeException $e) {
                throw new RuntimeException(
                    'Unable to establish FTP connection:'
                    . $e->getMessage()
                );
            }
        }
    }

    /**
     * Establishes a connection to the FTP server.
     *
     * @return void
     * @throws RuntimeException if unable to connect or authenticate.
     */
    private function connect(): void
    {
        if ($this->ssl && !$this->hasSslSupport()) {
            throw new RuntimeException(
                'This server has no SSL-FTP available.'
            );
        }

        $connection = $this->ssl
            ? ftp_ssl_connect($this->host, $this->port, $this->timeout)
            : ftp_connect($this->host, $this->port, $this->timeout);

        if (false === $connection) {
            throw new RuntimeException(
                sprintf('Could not connect to %s (port: %s).', $this->host, $this->port)
            );
        }

        $this->connection = $connection;

        if (!@ftp_login($this->connection, $this->username, $this->password)) {
            $this->close();

            throw new RuntimeException(sprintf('Could not login as %s.', $this->username));
        }

        if ($this->passive && !ftp_pasv($this->connection, true)) {
            $this->close();

            throw new RuntimeException('Could not turn passive mode on.');
        }

        if ($this->utf8) {
            ftp_raw($this->connection, 'OPTS UTF8 ON');
        }

        if ($this->directory !== '/') {
            try {
                $this->ensureDirectoryExists($this->directory, $this->create);
            } catch (RuntimeException $e) {
                $this->close();

                throw $e;
            }

            if (!ftp_chdir($connection, $this->directory)) {
                $this->close();

                throw new RuntimeException(sprintf('Could not change directory to %s.', $this->directory));
            }
        }
    }

    /**
     * Checks whether SSL-FTP support is available.
     *
     * @return bool True when ftp_ssl_connect() exists.
     */
    protected function hasSslSupport(): bool
    {
        return function_exists('ftp_ssl_connect');
    }

    /**
     * Closes the FTP connection.
     *
     * @return void
     */
    public function close(): void
    {
        $connection = $this->connection;

        if (!($connection instanceof Connection)) {
            return;
        }

        ftp_close($connection);
    }

    /**
     * Checks if the raw listing follows the Linux format.
     *
     * @param array<int, string> $info The array of information from the raw listing.
     * @return bool True if the listing is in Linux format, false otherwise.
     */
    private function isLinuxListing(array $info): bool
    {
        return count($info) >= 9;
    }
}
