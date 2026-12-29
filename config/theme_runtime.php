<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Corporate V1 Public Adapter Feature Flag
    |--------------------------------------------------------------------------
    |
    | Strictly OFF by default. Controls whether ThemeCanvasPageController
    | renders `corporate_v1` headers through the scoped CorporateV1TemplateAdapter
    | instead of the Legacy BlockRenderer path. Never readable from customer
    | block properties, request query strings, or untrusted database values.
    |
    */
    'corporate_v1_public_adapter' => (bool) env('THEME_RUNTIME_CORPORATE_V1_PUBLIC_ADAPTER', false),
];
