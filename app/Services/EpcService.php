<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class EpcService
{
    private const BASE_URL = 'https://epc.opendatacommunities.org/api/v1/domestic/search';

    private const AUTH_HEADER = 'Basic cnlhZGF2MjAxNzlAZ21haWwuY29tOjViNzJhZDUwMzQ0OGE5ZmJjNzBmYmJlMTU5YjUxNzIxOGNlNTMyYjU=';

    /**
     * Search EPC API by postcode and optional address.
     * Postcode: trimmed, no spaces.
     * Address: spaces replaced with + for query.
     */
    public function search(string $postcode, ?string $address = null): array
    {
        $postcode = str_replace(' ', '', trim($postcode));
        $address = $address !== null && $address !== '' ? str_replace(' ', '+', trim($address)) : null;

        $params = ['postcode' => $postcode];
        if ($address !== null) {
            $params['address'] = $address;
        }

        $response = Http::withHeaders([
            'Authorization' => self::AUTH_HEADER,
            'Accept' => 'application/json',
        ])->timeout(30)->get(self::BASE_URL, $params);

        return [
            'success' => $response->successful(),
            'status' => $response->status(),
            'body' => $response->json(),
            'raw' => $response->body(),
        ];
    }
}
