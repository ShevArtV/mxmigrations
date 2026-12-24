<?php

namespace MxMigrations\Platform\Modx2;

use MxMigrations\Model\ModelFilesystem;
use MxMigrations\Model\ModelMetadata;
use MxMigrations\Model\SchemaDocument;

final class ModelBuilder
{
    private \modX $modx;
    private ModelFilesystem $files;

    public function __construct(\modX $modx)
    {
        $this->modx = $modx;
        $this->files = new ModelFilesystem();
    }

    /** @return array{added: array<int, string>, changed: array<int, string>, removed: array<int, string>} */
    public function build(string $schemaPath, string $modelPath, bool $apply): array
    {
        /* Имена из схемы становятся путями: сначала проверка, потом сборка. */
        $schema = new SchemaDocument($schemaPath);
        $root = sys_get_temp_dir() . '/mxmigrations-model-' . getmypid() . '-' . bin2hex(random_bytes(4));
        try {
            if (!@mkdir($root, 0775, true) && !is_dir($root)) { throw new \RuntimeException('Не удалось создать ' . $root); }
            $manager = $this->modx->getManager();
            $generator = $manager ? $manager->getGenerator() : null;
            if (!$generator) { throw new \RuntimeException('xPDO generator недоступен.'); }
            if (!$generator->parseSchema($schemaPath, $root . '/')) {
                throw new \RuntimeException('xPDO не разобрал схему ' . $schemaPath . ' — проверьте её XML.');
            }
            $this->files->normalize($root);
            $built = $this->files->generatedRoot($root, $schema->getPackage());
            if ((new ModelMetadata($built))->isEmpty()) {
                throw new \RuntimeException('Схема ' . $schemaPath . ' не описывает ни одного объекта — модель не тронута.');
            }
            $previous = new ModelMetadata($modelPath);
            /* Третий аргумент пуст, когда файл хотят удалить: чужой файл в mysql/ остаётся. */
            $managed = static function (string $relative, string $path, ?string $replacement) use ($previous): bool {
                $relative = str_replace('\\', '/', strtolower($relative));
                if (basename($relative) === 'metadata.mysql.php') {
                    return $replacement !== null;
                }

                return strpos($relative, 'mysql/') === 0 && ($replacement !== null || $previous->owns($relative));
            };
            $diff = $this->files->diff($modelPath, $built, $managed);
            if ($apply) { $this->files->apply($modelPath, $built, $managed); }
            return $diff;
        } finally {
            $this->files->removeTree($root);
        }
    }
}
