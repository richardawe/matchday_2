<?php

/*
 * African Warriors: the 54-card deck of African warriors and rulers, shown on /warriors while it is
 * being made. Each card is one entry, in the order the gallery shows them; add the rest of the deck
 * here as the art is approved. Files live in public/images/warriors/ (never public/warriors/, which
 * would shadow the /warriors route). Width and height are the file's pixel size, so the page reserves
 * the space before the picture loads.
 */
return [
    'cards' => [
        [
            'image' => 'images/warriors/sundiata-ace-of-spades.jpg',
            'name' => 'Sundiata',
            'rank' => 'A of Spades',
            'alt' => 'Sundiata Keita, ace of spades: Lion of Mali, c.1235. Leadership 98, strategy 95, courage 97.',
            'width' => 719,
            'height' => 1005,
        ],
        [
            'image' => 'images/warriors/shaka-ace-of-clubs.jpg',
            'name' => 'Shaka',
            'rank' => 'A of Clubs',
            'alt' => 'Shaka, ace of clubs: founder of the Zulu, c.1816. Leadership 96, strategy 98, courage 95.',
            'width' => 719,
            'height' => 1005,
        ],
        [
            'image' => 'images/warriors/menelik-ii-ace-of-hearts.jpg',
            'name' => 'Menelik II',
            'rank' => 'A of Hearts',
            'alt' => 'Menelik II, ace of hearts: victor of Adwa, 1896. Leadership 97, strategy 96, courage 95.',
            'width' => 719,
            'height' => 1005,
        ],
        [
            'image' => 'images/warriors/njinga-ace-of-diamonds.jpg',
            'name' => 'Njinga',
            'rank' => 'A of Diamonds',
            'alt' => 'Queen Njinga, ace of diamonds: Queen of Ndongo, c.1624 to 1663. Leadership 96, strategy 98, courage 95.',
            'width' => 719,
            'height' => 1005,
        ],
    ],
];
