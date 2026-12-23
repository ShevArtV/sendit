<?php

/**
 * Сверяет настоящий тип загруженного файла с его расширением.
 */
final class siFileContent
{
    /** Типы, которые нельзя принимать ни под каким расширением. */
    private const DANGEROUS = '~^(text/html|text/xml|text/x-(php|shellscript|python|perl|ruby)|application/(xhtml\+xml|xml|x-(php|httpd-php|sh|shellscript|perl|executable|sharedlib|pie-executable|object|dosexec|msdownload|mach-binary)|vnd\.microsoft\.portable-executable|javascript)|text/javascript|image/svg)~';

    private const OLE = 'application/(msword|vnd\.ms-|x-ole-storage|cdfv2|octet-stream)|text/rtf|application/rtf';
    private const ZIP = 'application/(zip|x-zip|octet-stream|vnd\.(openxmlformats|oasis|ms-))';
    private const MEDIA = 'video/|audio/|application/(octet-stream|ogg|mp4|x-matroska)';

    /** Расширение => допустимые типы. Растровое изображение с чужим растровым расширением допустимо. */
    private const EXPECTED = [
        'jpg' => 'image/', 'jpeg' => 'image/', 'jpe' => 'image/', 'jfif' => 'image/', 'png' => 'image/',
        'gif' => 'image/', 'webp' => 'image/', 'bmp' => 'image/', 'tif' => 'image/', 'tiff' => 'image/',
        'ico' => 'image/',
        // старые версии libmagic не знают HEIC и AVIF
        'heic' => 'image/|video/|application/octet-stream', 'heif' => 'image/|video/|application/octet-stream',
        'avif' => 'image/|video/|application/octet-stream',
        'pdf' => 'application/pdf',
        'doc' => self::OLE . '|' . self::ZIP, 'xls' => self::OLE . '|' . self::ZIP, 'ppt' => self::OLE . '|' . self::ZIP,
        'docx' => self::ZIP, 'xlsx' => self::ZIP, 'pptx' => self::ZIP,
        'odt' => self::ZIP, 'ods' => self::ZIP, 'odp' => self::ZIP, 'zip' => self::ZIP,
        'rar' => 'application/(x-rar|vnd\.rar|octet-stream)', '7z' => 'application/(x-7z|octet-stream)',
        'mp4' => self::MEDIA, 'mov' => self::MEDIA, 'avi' => self::MEDIA, 'webm' => self::MEDIA, 'mkv' => self::MEDIA,
        'mp3' => self::MEDIA, 'wav' => self::MEDIA, 'ogg' => self::MEDIA, 'm4a' => self::MEDIA, 'm4v' => self::MEDIA,
    ];

    /**
     * @param string $path
     * @param string $extension
     * @return bool|null null — тип определить нечем (нет расширения PHP fileinfo)
     */
    public static function matches(string $path, string $extension): ?bool
    {
        if (!class_exists(\finfo::class)) {
            return null;
        }
        $mime = strtolower((string)(new \finfo(FILEINFO_MIME_TYPE))->file($path));

        return $mime === '' ? null : self::allowed($mime, strtolower($extension));
    }

    /**
     * @param string $mime
     * @param string $extension
     * @return bool
     */
    public static function allowed(string $mime, string $extension): bool
    {
        if (preg_match(self::DANGEROUS, $mime)) {
            return false;
        }
        $expected = self::EXPECTED[$extension] ?? '';

        return $expected === '' || (bool)preg_match('~^(' . $expected . ')~', $mime);
    }
}
