<?php

return [

    /*
    | Clé secrète FedaPay (sk_sandbox_... ou sk_live_...).
    | Tableau de bord FedaPay > Paramètres > Clés API.
    */
    'secret_key' => env('FEDAPAY_SECRET_KEY'),

    /* sandbox | live */
    'environment' => env('FEDAPAY_ENVIRONMENT', 'sandbox'),

    /* Secret de signature des webhooks (Tableau de bord > Webhooks) */
    'webhook_secret' => env('FEDAPAY_WEBHOOK_SECRET'),

    /* Écart maximal accepté (en secondes) entre l'horodatage signé et l'heure du serveur */
    'webhook_tolerance' => (int) env('FEDAPAY_WEBHOOK_TOLERANCE', 300),

    'currency' => 'XOF',

    /* Pays du numéro de téléphone du client, au format FedaPay (ex. bj, ci, sn) */
    'phone_country' => env('FEDAPAY_PHONE_COUNTRY', 'bj'),

    'timeout' => 15,

    'base_urls' => [
        'sandbox' => 'https://sandbox-api.fedapay.com/v1',
        'live' => 'https://api.fedapay.com/v1',
    ],
];
