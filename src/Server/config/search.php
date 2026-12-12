<?php

/*
| Search index settings.
|
| site_key: every Item this host indexes is written under this site key.
| max_take: the largest page a search may ask for.
| schemas:  per site, per content type ('*' for any type), the filter attributes and the slot each uses:
|     'attribute' => [kind, slot, label]   kind is term (1-10), number (1-10), date (1-5) or flag (1-5).
|   One name can map to different slots on different types. The Item mapper fills 'tag' from Item tags.
|
| Example for a property site:
|   'philpropertyguide' => [
|       'project' => [
|           'developer' => ['term', 1], 'district' => ['term', 2], 'status' => ['term', 3],
|           'priceMinPhp' => ['number', 1], 'areaMinM2' => ['number', 2],
|           'turnoverDate' => ['date', 1], 'rfo' => ['flag', 1],
|       ],
|       'guide' => ['topic' => ['term', 1], 'country' => ['term', 2]],
|       '*' => ['tag' => ['term', 1]],
|   ],
*/

$siteKey = env('SITE_KEY', 'default');

return [
    'site_key' => $siteKey,

    'max_take' => 100,

    'schemas' => [
        $siteKey => [
            '*' => [
                'tag' => ['term', 1, 'Tag'],
            ],
        ],
    ],
];
