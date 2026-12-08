<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\BlockFile;
use App\Modules\Communication\Contracts\FileUpload;
use App\Modules\Communication\Contracts\ImageUpload;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostFile;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\UploadProblem;
use App\Platform\Time\Clock;
use finfo;
use GdImage;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The files of posts on the tenant's disk, beside the documents of bookings and outside the
 * document root (FR-PUB-002 to FR-PUB-004, ADR-0099 item 8). An image is read as JPEG, PNG or WebP
 * by its content, cropped to the region the editor chose, narrowed to at most 2400 pixels and
 * written again, so only the crop is kept and its metadata is gone. The file of a file block passes the
 * checks of every upload and is kept as it came.
 */
final readonly class PostImages
{
    public const string TABLE = 'post_files';

    public const int MAX_WIDTH = 2400;

    private const string FOLDER = 'posts/';

    /** The scaled images for public output, by width and stored name (ADR-0100 item 6). */
    private const string SCALED = 'posts/scaled/';

    private const array TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** The most pixels an image may have, so that decoding it stays within memory (as for documents). */
    private const int PIXELS = 25_000_000;

    public function __construct(
        private DatabaseManager $databases,
        private Factory $disks,
        private Clock $clock,
        private BookingDocuments $documents,
    ) {}

    /** Stores the cropped image; its file id, or why not. */
    public function store(ImageUpload $upload, int $account): int|PostProblem
    {
        $bytes = @filesize($upload->path);
        if ($bytes === false) {
            return PostProblem::ImageNotAccepted;
        }
        if ($bytes > $this->documents->limits()->fileBytes()) {
            return PostProblem::ImageTooLarge;
        }
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($upload->path);
        $size = @getimagesize($upload->path);
        if ($size === false || $size[0] * $size[1] > self::PIXELS) {
            return PostProblem::ImageNotAccepted;
        }
        $content = @file_get_contents($upload->path);
        $image = in_array($type, self::TYPES, true) && is_string($content) && $upload->crop->valid() ? @imagecreatefromstring($content) : false;
        if (! $image instanceof GdImage) {
            return PostProblem::ImageNotAccepted;
        }
        $cropped = self::crop($image, $upload);
        if ($cropped === null) {
            return PostProblem::ImageNotAccepted;
        }

        return $this->write($cropped, $type === 'image/png' ? 'image/png' : 'image/jpeg', $upload->fileName, $account);
    }

    /**
     * Stores the file of a file block as it came, after the checks of every upload against the
     * tenant's limits (FR-PUB-022, ADR-0099 item 9); its file id, or why not.
     */
    public function storeFile(FileUpload $upload, int $account): int|PostProblem
    {
        $type = $this->documents->inspect($upload->path);
        if ($type === UploadProblem::TooLarge) {
            return PostProblem::FileTooLarge;
        }
        $content = $type instanceof DocumentType ? @file_get_contents($upload->path) : false;
        if (! $type instanceof DocumentType || ! is_string($content)) {
            return PostProblem::FileNotAccepted;
        }
        $name = self::storedName($type->mediaType());
        $this->disk()->put(self::FOLDER.$name, $content);

        return $this->db()->table(self::TABLE)->insertGetId([
            'kind' => 'file',
            'stored_name' => $name,
            'original_name' => mb_substr(basename($upload->fileName), 0, 255),
            'mime_type' => $type->mediaType(),
            'bytes' => strlen($content),
            'created_by' => $account,
            'created_at' => $this->clock->now(),
        ]);
    }

    /**
     * What is shown of the files, by id.
     *
     * @param  list<int>  $files
     * @return array<int, BlockFile>
     */
    public function describe(array $files): array
    {
        $described = [];
        foreach ($files === [] ? [] : $this->db()->table(self::TABLE)->whereIn('id', $files)->get() as $row) {
            $id = is_numeric($row->id ?? null) ? (int) $row->id : 0;
            $described[$id] = new BlockFile(
                $id,
                is_string($row->original_name ?? null) ? $row->original_name : '',
                is_string($row->mime_type ?? null) ? $row->mime_type : '',
                is_numeric($row->bytes ?? null) ? (int) $row->bytes : 0,
                is_numeric($row->width ?? null) ? (int) $row->width : null,
                is_numeric($row->height ?? null) ? (int) $row->height : null,
            );
        }

        return $described;
    }

    /** A copy of the file under a new id, or null when it does not exist. */
    public function copy(int $file, int $account): ?int
    {
        $row = $this->row($file);
        $content = $row === null ? null : $this->disk()->get(self::FOLDER.$row['stored_name']);
        if ($row === null || $content === null) {
            return null;
        }
        $name = self::storedName($row['mime_type']);
        $this->disk()->put(self::FOLDER.$name, $content);

        return $this->db()->table(self::TABLE)->insertGetId(['stored_name' => $name, 'created_by' => $account, 'created_at' => $this->clock->now()] + array_intersect_key($row, array_flip(['kind', 'original_name', 'mime_type', 'bytes', 'width', 'height'])));
    }

    /** Removes the file and its row. */
    public function delete(int $file): void
    {
        $row = $this->row($file);
        if ($row !== null) {
            $this->db()->table(self::TABLE)->where('id', $file)->delete();
            $this->disk()->delete([self::FOLDER.$row['stored_name'], ...array_map(static fn (int $width): string => self::SCALED.$width.'-'.$row['stored_name'], NewsPosts::IMAGE_WIDTHS)]);
        }
    }

    public function read(int $file): ?PostFile
    {
        $row = $this->row($file);
        $content = $row === null ? null : $this->disk()->get(self::FOLDER.$row['stored_name']);

        return $row === null || $content === null ? null : new PostFile($content, $row['mime_type'], $row['original_name']);
    }

    /**
     * An image scaled to a width, made on first request and kept beside the stored file; the stored
     * file itself when it is not wider. Null for a file that is not an image.
     */
    public function scaled(int $file, int $width): ?PostFile
    {
        $row = $this->row($file);
        if ($row === null || $row['kind'] !== 'image' || ! in_array($row['mime_type'], ['image/png', 'image/jpeg'], true)) {
            return null;
        }
        if ((int) $row['width'] <= $width) {
            return $this->read($file);
        }
        $path = self::SCALED.$width.'-'.$row['stored_name'];
        $content = $this->disk()->get($path);
        if ($content === null) {
            $original = $this->disk()->get(self::FOLDER.$row['stored_name']);
            $image = $original === null ? false : @imagecreatefromstring($original);
            $scaled = $image instanceof GdImage ? imagescale($image, $width) : false;
            if (! $scaled instanceof GdImage) {
                return null;
            }
            $content = self::encode($scaled, $row['mime_type']);
            $this->disk()->put($path, $content);
        }

        return new PostFile($content, $row['mime_type'], $row['original_name']);
    }

    /** @return array{width: int, height: int}|null */
    public function size(int $file): ?array
    {
        $row = $this->row($file);

        return $row === null ? null : ['width' => (int) $row['width'], 'height' => (int) $row['height']];
    }

    private static function crop(GdImage $image, ImageUpload $upload): ?GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $x = (int) round($upload->crop->x * $width);
        $y = (int) round($upload->crop->y * $height);
        $region = [
            'x' => $x,
            'y' => $y,
            'width' => max(1, min($width - $x, (int) round($upload->crop->width * $width))),
            'height' => max(1, min($height - $y, (int) round($upload->crop->height * $height))),
        ];
        $cropped = imagecrop($image, $region);
        if (! $cropped instanceof GdImage) {
            return null;
        }
        if (imagesx($cropped) > self::MAX_WIDTH) {
            $scaled = imagescale($cropped, self::MAX_WIDTH);

            return $scaled instanceof GdImage ? $scaled : null;
        }

        return $cropped;
    }

    private function write(GdImage $image, string $mimeType, string $fileName, int $account): int
    {
        $content = self::encode($image, $mimeType);
        $name = self::storedName($mimeType);
        $this->disk()->put(self::FOLDER.$name, $content);

        return $this->db()->table(self::TABLE)->insertGetId([
            'kind' => 'image',
            'stored_name' => $name,
            'original_name' => mb_substr(basename($fileName), 0, 255),
            'mime_type' => $mimeType,
            'bytes' => strlen($content),
            'width' => imagesx($image),
            'height' => imagesy($image),
            'created_by' => $account,
            'created_at' => $this->clock->now(),
        ]);
    }

    private static function encode(GdImage $image, string $mimeType): string
    {
        ob_start();
        if ($mimeType === 'image/png') {
            imagesavealpha($image, true);
            imagepng($image, null, 6);
        } else {
            imagejpeg($image, null, 85);
        }

        return (string) ob_get_clean();
    }

    private static function storedName(string $mimeType): string
    {
        return bin2hex(random_bytes(16)).match ($mimeType) {
            'image/png' => '.png',
            'image/jpeg' => '.jpg',
            'image/webp' => '.webp',
            'application/pdf' => '.pdf',
            default => '.bin',
        };
    }

    /** @return array{stored_name: string, mime_type: string, original_name: string, kind: string, bytes: int, width: ?int, height: ?int}|null */
    private function row(int $file): ?array
    {
        $row = $this->db()->table(self::TABLE)->where('id', $file)->first();
        if ($row === null) {
            return null;
        }

        /** @var array{stored_name: string, mime_type: string, original_name: string, kind: string, bytes: int, width: ?int, height: ?int} */
        return get_object_vars($row);
    }

    private function disk(): Filesystem
    {
        return $this->disks->disk('local');
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
