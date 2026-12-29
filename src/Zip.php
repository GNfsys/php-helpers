<?php

declare(strict_types=1);

namespace GNfsys\Helpers;

use GNfsys\Helpers\Exceptions\ArchiveException;
use GNfsys\Helpers\Exceptions\IOException;
use Throwable;
use ZipArchive;

class Zip
{
    /**
     * Add files and subdirectories in a folder to a zip file.
     *
     * @throws IOException
     * @throws ArchiveException
     */
    private static function addFolderToZip(string $folder, ZipArchive $archive, string $relativePath): void
    {
        $handle = opendir($folder);

        if ($handle === false) {
            throw new IOException('Cannot open folder: ' . $folder);
        }

        try {
            while (false !== $file = readdir($handle)) {
                if ($file === '.' || $file === '..') {
                    continue;
                }

                $fullPath = $folder . '/' . $file;
                $entryPath = $relativePath === '' ? $file : $relativePath . '/' . $file;

                if (is_file($fullPath)) {
                    if (!$archive->addFile($fullPath, $entryPath)) {
                        throw new ArchiveException('Cannot add file: ' . $entryPath);
                    }
                } elseif (is_dir($fullPath)) {
                    // Add sub-directory.
                    if (!$archive->addEmptyDir($entryPath)) {
                        throw new ArchiveException('Cannot add folder: ' . $entryPath);
                    }

                    self::addFolderToZip($fullPath, $archive, $entryPath);
                }
            }
        } finally {
            closedir($handle);
        }
    }

    /**
     * Zip a folder, throw on failure.
     *
     * The destination file is left untouched on failure.
     * Symbolic links are followed; broken ones and special files are skipped.
     *
     * @param string $source         Path of the directory to be zipped.
     * @param string $destination    Path of the output zip file.
     * @param bool   $inSubDirectory Use the directory source name to create a subfolder inside the archive.
     * @param bool   $overwrite      Replace the destination file if present.
     *
     * @throws ArchiveException
     * @throws IOException
     * @throws Throwable
     */
    public static function zipDirectoryOrFail(string $source, string $destination, bool $inSubDirectory = true, bool $overwrite = false): void
    {
        if (!is_dir($source) || !is_readable($source)) {
            throw new IOException('Cannot read source directory: ' . $source);
        }

        if (file_exists($destination) && !$overwrite) {
            throw new IOException('Destination file already exists and overwriting is disabled: ' . $destination);
        }

        $directory = basename($source);

        if ($directory === '.' || $directory === '..') {
            $directory = basename((string) realpath($source));
        }

        $temporary = $destination . '.' . bin2hex(random_bytes(8)) . '.tmp';

        $archive = new ZipArchive();

        if (true !== $code = $archive->open($temporary, ZipArchive::CREATE | ZipArchive::EXCL)) {
            throw new ArchiveException("[ERR: $code] Destination file cannot be opened for writing: $destination");
        }

        try {
            if ($inSubDirectory && !$archive->addEmptyDir($directory)) {
                throw new ArchiveException('Cannot add root subfolder');
            }

            self::addFolderToZip($source, $archive, $inSubDirectory ? $directory : '');
        } catch (Throwable $exception) {
            @$archive->close();

            @unlink($temporary);

            throw $exception;
        }

        if (!@$archive->close()) {
            @unlink($temporary);

            throw new ArchiveException('Cannot close zip archive');
        }

        // ZipArchive does not create a file for an empty archive, so write an empty zip manually:
        // just the "end of central directory" record, its signature followed by 18 zero bytes (no entries, no comment).
        if (!file_exists($temporary)) {
            @file_put_contents($temporary, "PK\x05\x06" . str_repeat("\0", 18));
        }

        if (!@rename($temporary, $destination)) {
            @unlink($temporary);

            throw new IOException('Cannot write destination file: ' . $destination);
        }
    }

    /**
     * Zip a folder.
     *
     * The destination file is left untouched on failure.
     * Symbolic links are followed; broken ones and special files are skipped.
     *
     * @param string $source         Path of the directory to be zipped.
     * @param string $destination    Path of the output zip file.
     * @param bool   $inSubDirectory Use the directory source name to create a subfolder inside the archive.
     * @param bool   $overwrite      Replace the destination file if present.
     */
    public static function zipDirectory(string $source, string $destination, bool $inSubDirectory = true, bool $overwrite = false): bool
    {
        try {
            self::zipDirectoryOrFail($source, $destination, $inSubDirectory, $overwrite);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
