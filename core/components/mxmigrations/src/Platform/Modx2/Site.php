<?php

/**
 * Поднимает MODX проекта и собирает для него раннер.
 */

namespace MxMigrations\Platform\Modx2;

use MxMigrations\Config\ProjectConfig;
use MxMigrations\Core\MigrationRunner;
use MxMigrations\Core\SecretMasker;

/**
 * @author Arthur Shevchenko (https://t.me/ShevArtV)
 */
class Site
{
    private ProjectConfig $config;
    private ?\modX $modx = null;

    public function __construct(ProjectConfig $config)
    {
        $this->config = $config;
    }

    /** Каталог core сайта без завершающей черты; MODX при этом не поднимается. */
    public function corePath(): string
    {
        $file = $this->config->getModxRoot() . '/config.core.php';
        if (!defined('MODX_CORE_PATH') && is_file($file)) {
            require_once $file;
        }

        return rtrim(defined('MODX_CORE_PATH') ? MODX_CORE_PATH : $this->config->getModxRoot() . '/core', '/\\');
    }

    public function runner(): MigrationRunner
    {
        $modx = $this->modx();
        $policy = $this->config->getPolicy();

        return new MigrationRunner(
            $this->config->getMigrationsPath(),
            new PdoJournal($modx, $this->config->getJournalTable()),
            new ModxExecutor($modx, PHP_BINARY, $policy),
            new MysqlLock($modx, $this->config->getLockName()),
            null,
            $this->config->isStrictOrder(),
            $policy,
            SecretMasker::fromSettings((array)$modx->config, [(string)($modx->connection->config['password'] ?? '')])
        );
    }

    public function modx(): \modX
    {
        if ($this->modx === null) {
            $this->modx = $this->boot();
        }

        return $this->modx;
    }

    private function boot(): \modX
    {
        $index = $this->config->getModxRoot() . '/index.php';
        if (!is_file($index)) {
            throw new \RuntimeException('index.php MODX не найден: ' . $index);
        }
        if (!defined('MODX_API_MODE')) {
            define('MODX_API_MODE', true);
        }
        /** @var mixed $modx */
        $modx = null;
        require $index;
        if (!$modx instanceof \modX) {
            throw new \RuntimeException('MODX не инициализирован после подключения ' . $index . '.');
        }
        $modx->getService('error', 'error.modError');
        $modx->setLogLevel(\xPDO::LOG_LEVEL_ERROR);

        return $modx;
    }
}
