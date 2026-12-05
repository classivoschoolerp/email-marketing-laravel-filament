<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * PUT /api/v1/delivery-servers/{uid} (F-Endpoints-to-impleme-015).
 *
 * Same writable surface as creation minus `type` — changing a server's driver
 * would re-open the D-47 whitelist decision on a row that already exists, so
 * the type is immutable over the API exactly as it is in the panel form.
 */
final class UpdateDeliveryServerRequest extends StoreDeliveryServerRequest
{
    public function rules(): array
    {
        return self::writableRules(creating: false);
    }
}
