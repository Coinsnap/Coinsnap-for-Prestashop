<?php
/**
 * Copyright since 2023 Coinsnap
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Coinsnap <dev@coinsnap.io>
 * @copyright Since 2023 Coinsnap
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

// The reason the payment server gave for refusing a request, for the log and the settings page.
class CoinsnapApiReason
{
    const MAX_LENGTH = 200;

    // The "message" of the API's error answer as one line of plain text, or '' when there is none
    // (for example when the server could not be reached). The caller escapes it for its output.
    public static function fromException(\Throwable $e): string
    {
        if (!$e instanceof \Coinsnap\Exception\RequestException) {
            return '';
        }
        $answer = json_decode($e->getResponseBody(), true);
        $message = is_array($answer) ? ($answer['message'] ?? '') : '';
        if (!is_string($message)) {
            return '';
        }
        // Not valid UTF-8 would make the page's escaping drop the whole message.
        if (!preg_match('//u', $message)) {
            return '';
        }
        $message = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', strip_tags($message)));
        if (preg_match('/^.{' . (self::MAX_LENGTH + 1) . '}/u', $message)) {
            preg_match('/^.{' . (self::MAX_LENGTH - 3) . '}/u', $message, $start);
            $message = $start[0] . '...';
        }

        return $message;
    }

    // "status 400: Webhook URL must be a valid HTTPS URL", or "status 0" when the server gave no reason.
    public static function forLog(\Throwable $e): string
    {
        $reason = self::fromException($e);

        return 'status ' . (int) $e->getCode() . ($reason !== '' ? ': ' . $reason : '');
    }

    // Appended to the settings page's own message; '' when the server gave no reason.
    public static function forMerchant(\Throwable $e): string
    {
        $reason = self::fromException($e);

        return $reason !== '' ? ' The server answered (' . (int) $e->getCode() . '): ' . $reason : '';
    }
}
