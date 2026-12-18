<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types = 1);

namespace Magento2\Tests\Modules;

use PHP_CodeSniffer\Files\LocalFile;
use PHP_CodeSniffer\Tests\Standards\AbstractSniffUnitTest;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class RegistrationUnitTest extends AbstractSniffUnitTest
{
    /**
     * Expected errors by file, relative to the fixture directory.
     *
     * @var array<string, array<int, int>>
     */
    private const ERRORS = [
        'Mismatch/registration.php' => [8 => 1],
        'Mismatch/etc/module.xml' => [3 => 1],
        'MissingModuleXml/registration.php' => [8 => 1],
    ];

    /**
     * @var string
     */
    private $modulesDir = '';

    /**
     * Every fixture is named registration.php or etc/module.xml, so the base name alone
     * does not tell them apart.
     *
     * @var string
     */
    private $currentFile = '';

    /**
     * Copy the fixture modules to a temporary directory.
     *
     * The test suite loads every .php file under Tests/ as a test class, so the fixtures are
     * stored as registration.inc and only get their real name in the copy.
     *
     * @inheritdoc
     */
    protected function getTestFiles($testFileBase): array
    {
        $source = __DIR__ . '/_files/RegistrationUnitTest/';
        $this->modulesDir = sys_get_temp_dir() . '/' . uniqid('RegistrationUnitTest', true) . '/';

        $testFiles = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source));
        foreach ($files as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($source));
            $target = $this->modulesDir . preg_replace('/registration\.inc$/', 'registration.php', $relative);
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0777, true);
            }
            copy($file->getPathname(), $target);
            $testFiles[] = $target;
        }
        sort($testFiles);

        return $testFiles;
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        if ($this->modulesDir !== '' && is_dir($this->modulesDir)) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->modulesDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->modulesDir);
        }
        parent::tearDown();
    }

    /**
     * @inheritdoc
     */
    public function generateFailureMessages(LocalFile $file)
    {
        $this->currentFile = substr($file->getFilename(), strlen($this->modulesDir));

        return parent::generateFailureMessages($file);
    }

    /**
     * @inheritdoc
     */
    public function getErrorList($testFile = '')
    {
        return self::ERRORS[$this->currentFile] ?? [];
    }

    /**
     * @inheritdoc
     */
    public function getWarningList($testFile = '')
    {
        return [];
    }
}
