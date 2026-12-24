<?php

/**
 * То, чем миграции двух линий MODX отличаются друг от друга.
 */

namespace MxMigrations\Recipe;

/**
 * @author Arthur Shevchenko (https://t.me/ShevArtV)
 */
class Platform
{
    public const MODX_TYPE = 'modX';
    public const SETTING_CLASS = 'modSystemSetting';
    public const ELEMENT_CLASS = 'modPlugin';
}
