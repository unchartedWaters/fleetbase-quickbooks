<?php

namespace Fleetbase\Quickbooks\Support;

/**
 * Turns what Intuit answered into a message Activity can show: plain words that say what to do,
 * never Intuit's own text or an HTTP status. The original detail, code and status stay in the
 * stored message's parameters, so they can still be read from the Activity row's stored error.
 * A fault with no explanation here is shown with Intuit's words after a plain sentence.
 */
class IntuitFaults
{
    private const PREFIX = 'quickbooks.messages.';

    /** Intuit fault code => explanation. Codes seen in the sandbox or listed in Intuit's error reference. */
    private const BY_CODE = [
        '610'  => 'not-found',
        '2010' => 'invalid-property',
        '2050' => 'too-long',
        '2500' => 'invalid-reference',
        '5010' => 'changed-meanwhile',
        '6140' => 'duplicate-number',
        '6220' => 'open-balance',
        '6240' => 'duplicate-name',
    ];

    /**
     * Intuit often files different problems under one business validation code (6000), so these
     * are found by what the detail says. First match wins.
     */
    private const BY_DETAIL = [
        '/multi[\s-]?currency/i'                                         => 'multi-currency',
        '/clos(?:ed|ing)\s+(?:the\s+)?(?:books|date)|books.{0,20}clos/i' => 'closed-books',
    ];

    /** HTTP status => explanation, for an answer with no Intuit detail. */
    private const BY_STATUS = [
        401 => 'quickbooks.messages.access-token-refused',
        403 => self::PREFIX . 'fault.forbidden',
        404 => self::PREFIX . 'fault.not-found',
        429 => 'quickbooks.messages.rate-limited',
    ];

    /**
     * The stored message for a failed request. The status, code and detail are kept as
     * parameters for whoever reads the stored row; the explanation does not show them.
     */
    public static function encode(int $status, string $detail = '', ?string $code = null): string
    {
        $detail = trim($detail);
        $code   = $code === null || $code === '' ? null : $code;
        $params = ['status' => (string) $status];
        if ($code !== null) {
            $params['code'] = $code;
        }
        if ($detail !== '') {
            $params['detail'] = $detail;
        }

        return Translation::encode(self::key($status, $detail, $code), $params);
    }

    private static function key(int $status, string $detail, ?string $code): string
    {
        // A refused sign-in or a rate limit means the same whatever Intuit added to it.
        if ($status === 401 || $status === 429) {
            return self::BY_STATUS[$status];
        }
        foreach (self::BY_DETAIL as $pattern => $name) {
            if (preg_match($pattern, $detail) === 1) {
                return self::PREFIX . 'fault.' . $name;
            }
        }
        if ($code !== null && isset(self::BY_CODE[$code]) === true) {
            return self::PREFIX . 'fault.' . self::BY_CODE[$code];
        }
        if ($detail !== '') {
            return self::PREFIX . 'fault.unknown';
        }
        if (isset(self::BY_STATUS[$status]) === true) {
            return self::BY_STATUS[$status];
        }

        return self::PREFIX . 'fault.' . ($status >= 500 ? 'server' : 'unprocessed');
    }
}
