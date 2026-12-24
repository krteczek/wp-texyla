<?php

declare(strict_types=1);

namespace Texyla;

/**
 * Building errors and warnings for the endpoint response.
 *
 * Internal class.
 *
 * @internal
 */
final class ConfigMessages
{
    /**
     * Adds an error. The English text in `$message` is a fallback; the
     * client translates the message by `$code` and fills `$params` into it
     * (e.g. the syntax name).
     *
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     * @param array<string, int|string> $params Variable parts of the message; the
     *     `reason` item distinguishes variants of the same code
     */
    public static function addError(
        array &$messages,
        string $code,
        string $message,
        array $params = [],
    ): void {
        $entry = [
            'code' => $code,
            'message' => $message,
        ];

        if ($params !== []) {
            $entry['params'] = $params;
        }

        $messages['error'][] = $entry;
    }

    /**
     * Adds a warning. The English text in `$message` is a fallback; the
     * client translates the message by `$code` and fills `$params` into it
     * (e.g. the syntax name).
     *
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     * @param array<string, int|string> $params Variable parts of the message; the
     *     `reason` item distinguishes variants of the same code
     */
    public static function addWarning(
        array &$messages,
        string $code,
        string $message,
        array $params = [],
    ): void {
        $entry = [
            'code' => $code,
            'message' => $message,
        ];

        if ($params !== []) {
            $entry['params'] = $params;
        }

        $messages['warning'][] = $entry;
    }
}
