<?php
declare(strict_types=1);

namespace Crowd\Model\Behavior;

use ArrayObject;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\I18n\Number;
use Cake\ORM\Behavior;
use Cake\Routing\Asset;
use Cake\Validation\Validator;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use function Cake\I18n\__d;

/**
 * Profile pictures: an upload in `avatar_file` is checked (an image of an
 * allowed type, not too large), stored under a random name in the avatar
 * folder (`Crowd.profile.avatar.path`) and its file name kept in `avatar`.
 * `avatar_remove` removes the picture. Replaced and removed pictures and
 * those of deleted records are deleted. Needs no image extension (GD).
 *
 * Usable on the app's own profile table: `$this->addBehavior('Crowd.Avatar')`.
 */
class AvatarBehavior extends Behavior
{
    /**
     * Image types PHP detects, by file extension.
     *
     * @var array<string, int>
     */
    protected const TYPES = [
        'jpg' => IMAGETYPE_JPEG,
        'png' => IMAGETYPE_PNG,
        'gif' => IMAGETYPE_GIF,
        'webp' => IMAGETYPE_WEBP,
    ];

    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        // Column with the file name.
        'field' => 'avatar',
        // Form fields: the upload and the "remove picture" checkbox.
        'fileField' => 'avatar_file',
        'removeField' => 'avatar_remove',
    ];

    /**
     * Files to write and delete after saving, by entity.
     *
     * @var array<int, array{write: ?string, content: ?string, delete: ?string}>
     */
    protected array $pending = [];

    /**
     * The avatar folder: `Crowd.profile.avatar.path`, below webroot/ or
     * absolute, with a directory separator at the end.
     *
     * @return string
     */
    public static function directory(): string
    {
        $path = (string)Configure::read('Crowd.profile.avatar.path', 'files/crowd/avatars');
        $path = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        if (!static::isAbsolute($path)) {
            $path = rtrim((string)Configure::read('App.wwwRoot', WWW_ROOT), '/\\') . DIRECTORY_SEPARATOR . $path;
        }

        return $path . DIRECTORY_SEPARATOR;
    }

    /**
     * URL of a stored picture: below `Crowd.profile.avatar.url`, else below
     * the folder's path in webroot/. Null for an unusable file name, or for
     * a folder outside webroot/ without a configured URL.
     *
     * @param string|null $file Stored file name
     * @return string|null
     */
    public static function url(?string $file): ?string
    {
        if ($file === null || !static::isStoredName($file)) {
            return null;
        }
        $base = Configure::read('Crowd.profile.avatar.url');
        if (is_string($base) && $base !== '') {
            return rtrim($base, '/') . '/' . $file;
        }
        // Judge the path as configured: trimming first turns "/var/…" into
        // a webroot path.
        $path = str_replace('\\', '/', (string)Configure::read('Crowd.profile.avatar.path', ''));
        if (static::isAbsolute($path)) {
            return null;
        }
        $path = trim($path, '/');
        if ($path === '') {
            return null;
        }

        return Asset::url($path . '/' . $file, ['plugin' => false]);
    }

    /**
     * Whether a name looks like one this behavior gave out (no paths).
     *
     * @param string $file File name
     * @return bool
     */
    public static function isStoredName(string $file): bool
    {
        return (bool)preg_match('/^[a-f0-9]{16,40}\.(jpg|png|gif|webp)$/', $file);
    }

    /**
     * @param string $path Path
     * @return bool
     */
    protected static function isAbsolute(string $path): bool
    {
        return (bool)preg_match('#^([a-zA-Z]:)?[\\\\/]#', $path);
    }

    /**
     * Rules for the upload, in every validation set of the table.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Validation\Validator $validator Validator
     * @param string $name Validation set
     * @return void
     */
    public function buildValidator(EventInterface $event, Validator $validator, string $name): void
    {
        $field = (string)$this->getConfig('fileField');
        $validator
            ->allowEmptyFile($field)
            ->add($field, 'avatar', [
                'rule' => fn(mixed $value): string|bool => $this->check($value),
                'last' => true,
            ]);
    }

    /**
     * True, or what is wrong with the upload.
     *
     * @param mixed $file Upload
     * @return string|bool
     */
    public function check(mixed $file): string|bool
    {
        if (!$file instanceof UploadedFileInterface) {
            return __d('crowd', 'Please choose a picture.');
        }
        if ($file->getError() === UPLOAD_ERR_NO_FILE) {
            return true;
        }
        $maxSize = (int)Configure::read('Crowd.profile.avatar.maxSize', 2000000);
        $tooLarge = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || (int)$file->getSize() > $maxSize;
        if ($tooLarge) {
            return __d('crowd', 'The picture may be at most {0}.', Number::toReadableSize($maxSize));
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            return __d('crowd', 'The picture could not be uploaded.');
        }
        if ($this->extension($this->content($file)) === null) {
            return __d('crowd', 'Please choose a picture of type {0}.', implode(', ', array_map(
                'strtoupper',
                $this->types(),
            )));
        }

        return true;
    }

    /**
     * New upload: random file name now, the file itself after saving.
     * Removal: no picture any more.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $field = (string)$this->getConfig('field');
        $file = $entity->get((string)$this->getConfig('fileField'));
        $old = $entity->getOriginal($field);
        $old = is_string($old) && $old !== '' ? $old : null;

        if ($file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_OK) {
            $content = $this->content($file);
            $extension = $this->extension($content);
            if ($extension === null) {
                return;
            }
            $name = bin2hex(random_bytes(8)) . '.' . $extension;
            $entity->set($field, $name);
            $this->pending[spl_object_id($entity)] = ['write' => $name, 'content' => $content, 'delete' => $old];
        } elseif ($entity->get((string)$this->getConfig('removeField')) && $old !== null) {
            $entity->set($field, null);
            $this->pending[spl_object_id($entity)] = ['write' => null, 'content' => null, 'delete' => $old];
        }
        $entity->unset([(string)$this->getConfig('fileField'), (string)$this->getConfig('removeField')]);
    }

    /**
     * Write the new picture, delete the replaced one. A failed write
     * throws, so the save is rolled back.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $id = spl_object_id($entity);
        $job = $this->pending[$id] ?? null;
        unset($this->pending[$id]);
        if ($job === null) {
            return;
        }
        if ($job['write'] !== null) {
            $dir = static::directory();
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException(sprintf('Cannot create the avatar folder %s.', $dir));
            }
            if (file_put_contents($dir . $job['write'], (string)$job['content']) === false) {
                throw new RuntimeException(sprintf('Cannot write the picture %s.', $dir . $job['write']));
            }
        }
        $this->deleteFile($job['delete']);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity, ArrayObject $options): void
    {
        $file = $entity->get((string)$this->getConfig('field'));
        $this->deleteFile(is_string($file) ? $file : null);
    }

    /**
     * @param string|null $file Stored file name
     * @return void
     */
    protected function deleteFile(?string $file): void
    {
        if ($file === null || !static::isStoredName($file)) {
            return;
        }
        $path = static::directory() . $file;
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * @param \Psr\Http\Message\UploadedFileInterface $file Upload
     * @return string
     */
    protected function content(UploadedFileInterface $file): string
    {
        $stream = $file->getStream();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $content = $stream->getContents();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return $content;
    }

    /**
     * File extension of an allowed image, judged by its content.
     *
     * @param string $content File content
     * @return string|null
     */
    protected function extension(string $content): ?string
    {
        if ($content === '') {
            return null;
        }
        // Damaged files give a notice besides false.
        set_error_handler(fn(): bool => true);
        try {
            $info = getimagesizefromstring($content);
        } finally {
            restore_error_handler();
        }
        if ($info === false) {
            return null;
        }
        foreach ($this->types() as $extension) {
            if ((static::TYPES[$extension] ?? null) === $info[2]) {
                return $extension;
            }
        }

        return null;
    }

    /**
     * Allowed types: `Crowd.profile.avatar.types`.
     *
     * @return list<string>
     */
    protected function types(): array
    {
        $types = (array)Configure::read('Crowd.profile.avatar.types', array_keys(static::TYPES));
        $types = array_map(fn($type): string => strtolower((string)$type), $types);

        return array_values(array_intersect($types, array_keys(static::TYPES)));
    }
}
