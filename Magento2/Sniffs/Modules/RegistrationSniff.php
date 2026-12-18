<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types = 1);

namespace Magento2\Sniffs\Modules;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * Checks that a module's registration.php and etc/module.xml declare the same module name.
 *
 * Runs on both files, so a change to either one is checked against the other.
 *
 * phpcs:disable Magento2.Functions.DiscouragedFunction -- a sniff has no Magento filesystem to use
 */
class RegistrationSniff implements Sniff
{
    private const NAME_MISMATCH = 'NameMismatch';
    private const MODULE_XML_MISSING = 'ModuleXmlMissing';

    private const REGISTRAR = \Magento\Framework\Component\ComponentRegistrar::class;

    /**
     * @inheritdoc
     */
    public function register(): array
    {
        return [T_OPEN_TAG, T_INLINE_HTML];
    }

    /**
     * @inheritdoc
     */
    public function process(File $phpcsFile, $stackPtr)
    {
        $path = str_replace('\\', '/', $phpcsFile->getFilename());

        if (basename($path) === 'registration.php') {
            $this->processRegistration($phpcsFile, dirname($path));
        } elseif (substr($path, -strlen('/etc/module.xml')) === '/etc/module.xml') {
            $this->processModuleXml($phpcsFile, dirname($path, 2));
        }

        return $phpcsFile->numTokens;
    }

    /**
     * Compare each module registered in registration.php with the sibling etc/module.xml.
     *
     * @param File $phpcsFile
     * @param string $moduleDir
     * @return void
     */
    private function processRegistration(File $phpcsFile, string $moduleDir): void
    {
        $registrations = $this->getRegistrations($phpcsFile->getTokensAsString(0, $phpcsFile->numTokens));
        if ($registrations === []) {
            return;
        }

        $moduleXml = $moduleDir . '/etc/module.xml';
        if (!is_file($moduleXml)) {
            foreach ($registrations as $registration) {
                $phpcsFile->addErrorOnLine(
                    'Module "%s" is registered, but etc/module.xml does not exist.',
                    $registration['line'],
                    self::MODULE_XML_MISSING,
                    [$registration['name']]
                );
            }
            return;
        }

        $declared = $this->getModuleXmlName((string) file_get_contents($moduleXml));
        if ($declared === null) {
            return;
        }

        foreach ($registrations as $registration) {
            if ($registration['name'] !== $declared['name']) {
                $phpcsFile->addErrorOnLine(
                    'Module is registered as "%s", but etc/module.xml declares "%s".',
                    $registration['line'],
                    self::NAME_MISMATCH,
                    [$registration['name'], $declared['name']]
                );
            }
        }
    }

    /**
     * Compare the module declared in etc/module.xml with the sibling registration.php.
     *
     * @param File $phpcsFile
     * @param string $moduleDir
     * @return void
     */
    private function processModuleXml(File $phpcsFile, string $moduleDir): void
    {
        $declared = $this->getModuleXmlName($phpcsFile->getTokensAsString(0, $phpcsFile->numTokens));
        $registration = $moduleDir . '/registration.php';
        if ($declared === null || !is_file($registration)) {
            return;
        }

        $registrations = $this->getRegistrations((string) file_get_contents($registration));
        if ($registrations === []) {
            return;
        }

        $names = array_column($registrations, 'name');
        if (!in_array($declared['name'], $names, true)) {
            $phpcsFile->addErrorOnLine(
                'Module is declared as "%s", but registration.php registers "%s".',
                $declared['line'],
                self::NAME_MISMATCH,
                [$declared['name'], implode('", "', $names)]
            );
        }
    }

    /**
     * Get the name and line of the <module> node, or null if the file cannot be read.
     *
     * @param string $xml
     * @return array{name: string, line: int}|null
     */
    private function getModuleXmlName(string $xml): ?array
    {
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml);
        libxml_use_internal_errors($previous);
        if ($document === false) {
            return null;
        }

        $modules = $document->xpath('/config/module[@name]');
        if (empty($modules)) {
            return null;
        }

        return [
            'name' => (string) $modules[0]['name'],
            'line' => dom_import_simplexml($modules[0])->getLineNo(),
        ];
    }

    /**
     * Find ComponentRegistrar::register(ComponentRegistrar::MODULE, '<literal>', __DIR__) calls.
     *
     * Calls with any other component type, a non-literal name or another path are ignored,
     * since the module they register cannot be known without running the code.
     *
     * @param string $code
     * @return array<int, array{name: string, line: int}>
     */
    private function getRegistrations(string $code): array
    {
        $tokens = array_values(array_filter(
            token_get_all($code),
            static function ($token): bool {
                return !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
            }
        ));

        $registrations = [];
        $count = count($tokens);
        for ($i = 0; $i < $count - 3; $i++) {
            if (!$this->isRegistrar($tokens[$i])
                || !$this->is($tokens[$i + 1], T_DOUBLE_COLON)
                || !$this->is($tokens[$i + 2], T_STRING, 'register')
                || $tokens[$i + 3] !== '('
            ) {
                continue;
            }

            $arguments = $this->getArguments($tokens, $i + 4);
            if (count($arguments) !== 3
                || count($arguments[0]) !== 3
                || !$this->isRegistrar($arguments[0][0])
                || !$this->is($arguments[0][1], T_DOUBLE_COLON)
                || !$this->is($arguments[0][2], T_STRING, 'MODULE')
                || count($arguments[1]) !== 1
                || !$this->is($arguments[1][0], T_CONSTANT_ENCAPSED_STRING)
                || count($arguments[2]) !== 1
                || !$this->is($arguments[2][0], T_DIR)
            ) {
                continue;
            }

            $registrations[] = [
                'name' => stripslashes(substr($arguments[1][0][1], 1, -1)),
                'line' => $arguments[1][0][2],
            ];
        }

        return $registrations;
    }

    /**
     * Split the tokens of a call's argument list, starting after its opening parenthesis.
     *
     * @param array $tokens
     * @param int $start
     * @return array<int, array>
     */
    private function getArguments(array $tokens, int $start): array
    {
        $arguments = [[]];
        $depth = 0;
        $count = count($tokens);
        for ($i = $start; $i < $count; $i++) {
            $token = $tokens[$i];
            if (in_array($token, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($token, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    return $arguments[count($arguments) - 1] === [] ? array_slice($arguments, 0, -1) : $arguments;
                }
                $depth--;
            } elseif ($token === ',' && $depth === 0) {
                $arguments[] = [];
                continue;
            }
            $arguments[count($arguments) - 1][] = $token;
        }

        return [];
    }

    /**
     * Whether the token names ComponentRegistrar, imported or fully qualified.
     *
     * @param array|string $token
     * @return bool
     */
    private function isRegistrar($token): bool
    {
        if (!is_array($token)) {
            return false;
        }
        if ($token[0] === T_STRING) {
            return $token[1] === 'ComponentRegistrar';
        }

        return $token[0] === T_NAME_FULLY_QUALIFIED && ltrim($token[1], '\\') === self::REGISTRAR;
    }

    /**
     * Whether the token has the given type and, if given, content.
     *
     * @param array|string $token
     * @param int $type
     * @param string|null $content
     * @return bool
     */
    private function is($token, int $type, ?string $content = null): bool
    {
        return is_array($token) && $token[0] === $type && ($content === null || $token[1] === $content);
    }
}
