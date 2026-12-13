<?php

return [

    /*
    | Key of the hash chain of the insurance history and audit log. Empty: derived from APP_KEY. Set it
    | (and keep it) when APP_KEY is rotated, otherwise the chain no longer verifies.
    */
    'chain_key' => env('INSURANCE_CHAIN_KEY'),

];
