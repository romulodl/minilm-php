<?php

declare(strict_types=1);

namespace MinilmPhp\Tests;

use MinilmPhp\Model\MiniLM;
use MinilmPhp\Model\ModelLoader;

/**
 * One copy of the real model shared by every test class that needs it.
 *
 * Loading takes ~1 s and ~310 MB, so test classes share this instance instead
 * of each loading their own.
 */
final class SharedModel
{
    /** Converted model directory. */
    public const DIR = __DIR__ . '/../models/all-minilm-l6-v2';

    private static ?MiniLM $model = null;
    private static ?ModelLoader $loader = null;

    /**
     * Whether the model has been downloaded and converted.
     *
     * @return bool True if tests on the real model can run.
     */
    public static function available(): bool
    {
        return is_file(self::DIR . '/weights.php');
    }

    /**
     * The shared MiniLM instance, loaded on first use.
     *
     * @return MiniLM The model.
     */
    public static function model(): MiniLM
    {
        return self::$model ??= MiniLM::load(self::DIR);
    }

    /**
     * The shared weight loader, opened on first use.
     *
     * @return ModelLoader The loader.
     */
    public static function loader(): ModelLoader
    {
        return self::$loader ??= ModelLoader::load(self::DIR);
    }
}
