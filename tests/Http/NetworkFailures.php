<?php

declare(strict_types=1);

namespace Tests\Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\NetworkException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use Throwable;

/**
 * The connection failures Guzzle reports, built for the installed major the way its
 * cURL handler builds them: Guzzle 8 has an exception class per stage, Guzzle 7 puts
 * the cURL error number in the handler context.
 */
final class NetworkFailures
{
    /**
     * The connection was never made (cURL 7, couldn't connect): the request never left.
     */
    public static function connect(string $method = 'POST'): Throwable
    {
        $request = new Request($method, 'test');

        return Timeouts::typed()
            ? new ConnectException('cURL error 7: Failed to connect', $request)
            : new ConnectException('cURL error 7: Failed to connect', $request, null, ['errno' => 7]);
    }

    /**
     * The connection closed before any response (cURL 52, empty reply): the request was sent.
     */
    public static function emptyReply(string $method = 'POST'): Throwable
    {
        $request = new Request($method, 'test');

        // Guzzle 7 reports cURL 52 as a ConnectException
        return Timeouts::typed()
            ? new NetworkException('cURL error 52: Empty reply from server', $request)
            : new ConnectException('cURL error 52: Empty reply from server', $request, null, ['errno' => 52]);
    }

    /**
     * Receiving the response failed (cURL 56, recv failure): the request was sent.
     */
    public static function recvFailure(string $method = 'POST'): Throwable
    {
        $request = new Request($method, 'test');

        return Timeouts::typed()
            ? new NetworkException('cURL error 56: Recv failure: Connection reset by peer', $request)
            : new RequestException('cURL error 56: Recv failure: Connection reset by peer', $request, null, null, ['errno' => 56]);
    }
}
