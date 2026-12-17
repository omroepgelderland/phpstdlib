<?php

declare(strict_types=1);

namespace OmroepGelderland\Stdlib;

use OmroepGelderland\Stdlib\exception\YourlsException;
use OmroepGelderland\Stdlib\exception\YourlsTooManyRequestsException;

/**
 * Communication with the short URL generator.
 */
class Yourls
{
    private \GuzzleHttp\Client $client;

    /**
     * @param $url URL for the YOURLS API.
     * @param $log Log object for messages (optional)
     */
    public function __construct(
        string $url,
        private readonly ?Log $log = null,
    ) {
        $this->client = new \GuzzleHttp\Client([
            'base_uri' => $url,
        ]);
    }

    /**
     * Retrieves the short URL from the API.
     *
     * @param array<string, array<array-key, bool|float|int|string|null>|bool|float|int|string|null> $params
     * Associative array with query parameters.
     * @param $attempts Number of attempts for HTTP errors. Used only for recursion.
     *
     * @return string Short url
     *
     * @throws YourlsException
     * @throws YourlsTooManyRequestsException
     */
    private function getQuery(
        array $params,
        int $attempts = 3,
    ): string {
        try {
            $res = $this->client->post('', [
                'form_params' => $params,
            ]);
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            if ($e->getCode() === 400) {
                // For existing short URLs, the API returns a 400 error containing
                // the short URL in the response.
                $res = $e->getResponse();
            } elseif ($e->getCode() === 429 && $attempts > 0) {
                $this->log?->notice("Yourls too many requests");
                \sleep(10);
                return $this->getQuery($params, $attempts - 1);
            } elseif ($e->getCode() === 429) {
                throw new YourlsTooManyRequestsException(
                    $e->getMessage(),
                    $e->getCode(),
                    $e,
                );
            } else {
                throw new YourlsException(
                    $e->getMessage(),
                    $e->getCode(),
                    $e,
                );
            }
        }
        $response = $res->getBody()->getContents();
        $http_code = $res->getStatusCode();
        /**
         * @var object{
         *     status: 'success'|'fail',
         *     code: ''|'error:url',
         *     message: string,
         *     errorCode: ''|numeric-string,
         *     statusCode: int|numeric-string,
         *     url: object{
         *         keyword: string,
         *         url: string,
         *         title: string,
         *         date: string,
         *         ip: string,
         *         clicks?: int
         *     },
         *     title: string,
         *     shorturl: string
         * }|mixed $response_data
         */
        $response_data = \json_decode($response);
        if (!\is_object($response_data)) {
            $response_data = new \stdClass();
        }
        if (\property_exists($response_data, 'shorturl')) {
            return $response_data->shorturl;
        }

        // Errors
        if ($http_code === 400 && \property_exists($response_data, 'message')) {
            throw new YourlsException($response_data->message);
        }
        if ($attempts > 0) {
            \sleep(1);
            return $this->getQuery($params, $attempts - 1);
        } elseif (isset($e)) {
            throw $e;
        } else {
            throw new YourlsException("{$http_code} {$response}", $http_code);
        }
    }

    /**
     * Generates a short URL or retrieves an existing short URL.
     *
     * @param $url The URL without a query string.
     * @param array<string, mixed> $url_params Optional query string parameters.
     *
     * @return string The shortened URL
     *
     * @throws YourlsException
     * @throws YourlsTooManyRequestsException
     */
    public function getShortUrl(string $url, array $url_params = []): string
    {
        $url_with_params = createUrlWithQueryString($url, $url_params);
        $params = [
            'action' => 'shorturl',
            'format' => 'json',
            'url' => $url_with_params,
        ];
        $shorturl = $this->getQuery($params);
        return \str_replace('http://', 'https://', $shorturl);
    }
}
