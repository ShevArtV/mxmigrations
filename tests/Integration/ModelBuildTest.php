<?php

namespace MxMigrations\Tests\Integration;

/** Сборка классов модели и таблицы по схеме. */
final class ModelBuildTest extends CliTestCase
{
    private const NAMED = '<?xml version="1.0"?><model package="mxmt" baseClass="xPDOObject" platform="mysql" version="1.1">'
        . '<object class="%s" table="mxmt_named" extends="xPDOSimpleObject"/></model>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->config['models'] = ['mxmt' => ['schema_path' => $this->dir . '/mxmt.xml', 'model_path' => $this->dir . '/model/mxmt']];
        mkdir($this->dir . '/model/mxmt', 0775, true);
        $this->schema(['mxmtItem' => 'mxmt_items', 'mxmtOld' => 'mxmt_olds']);
        $this->assertCode(0, $this->mx('model:build', '--apply'));
        self::assertFileExists($this->path('mxmtold.class.php'));
    }

    public function testOnlyClassesRemovedFromSchemaDisappear(): void
    {
        file_put_contents($this->path('custom.class.php'), '<?php // свой');
        $this->schema(['mxmtItem' => 'mxmt_items']);

        $this->assertCode(0, $this->mx('model:build'));
        self::assertFileExists($this->path('mxmtold.class.php'));

        $this->assertCode(0, $this->mx('model:build', '--apply'));

        self::assertFileDoesNotExist($this->path('mxmtold.class.php'));
        self::assertFileExists($this->path('mxmtitem.class.php'));
        self::assertFileExists($this->path('custom.class.php'));
        self::assertSame([], glob($this->dir . '/model/mxmt/*/*.mxm-*'));
    }

    /** @dataProvider unusableSchemas */
    public function testUnusableSchemaChangesNothing(string $schema): void
    {
        file_put_contents($this->dir . '/mxmt.xml', $schema);
        $before = $this->snapshot();

        $result = $this->mx('model:build', '--apply');

        self::assertNotSame(0, $result[0], $result[1]);
        self::assertSame($before, $this->snapshot());
    }

    /** @return array<string, array{0: string}> */
    public static function unusableSchemas(): array
    {
        return [
            'без объектов' => ['<?xml version="1.0"?><model package="mxmt" baseClass="xPDOObject" platform="mysql" version="1.1"/>'],
            'имя класса с путём' => [str_replace('%s', '../mxmtEscaped', self::NAMED)],
            'имя класса с кодом' => [str_replace('%s', 'mxmtA{}', self::NAMED)],
            'имя таблицы с кавычкой' => [str_replace('mxmt_named', 'mxmt`named', str_replace('%s', 'mxmtNamed', self::NAMED))],
            'битый XML' => ['<?xml version="1.0"?><model package="mxmt"><object'],
        ];
    }

    public function testLinkedFileIsNotOverwritten(): void
    {
        $outside = $this->dir . '/outside.php';
        file_put_contents($outside, 'чужое');
        unlink($this->path('mxmtitem.map.inc.php'));
        symlink($outside, $this->path('mxmtitem.map.inc.php'));

        $result = $this->mx('model:build', '--apply');

        self::assertNotSame(0, $result[0], $result[1]);
        self::assertSame('чужое', file_get_contents($outside));
    }

    public function testCreateTablesRecipe(): void
    {
        $new = ['new', 'tables', '--recipe=create-tables', '--package=mxmt', '--model-path=' . $this->dir . '/model/', '--apply'];
        $this->assertCode(0, $this->mx(...array_merge($new, ['--classes=mxmtItem,mxmtOld'])));

        $this->assertCode(0, $this->mx('up'));

        self::assertTrue($this->hasTable('mxmt_items'));
        self::assertTrue($this->hasTable('mxmt_olds'));
    }

    /** @param array<string, string> $objects класс => таблица */
    private function schema(array $objects): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<model package="mxmt" baseClass="xPDOObject" platform="mysql" defaultEngine="InnoDB" version="1.1">';
        foreach ($objects as $class => $table) {
            $xml .= '<object class="' . $class . '" table="' . $table . '" extends="xPDOSimpleObject">'
                . '<field key="name" dbtype="varchar" precision="50" phptype="string" null="false" default=""/></object>';
        }
        file_put_contents($this->dir . '/mxmt.xml', $xml . '</model>');
    }

    private function path(string $file): string
    {
        return $this->dir . '/model/mxmt/mysql/' . $file;
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        $files = [];
        foreach (array_merge((array)glob($this->dir . '/model/mxmt/*.php'), (array)glob($this->path('*'))) as $path) {
            $files[$path] = (string)md5_file($path);
        }

        return $files;
    }
}
