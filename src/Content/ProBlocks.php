<?php
declare(strict_types=1);

namespace Flow\Content;

/**
 * A Pro kiegészítő elemeinek mezői. A magban vannak, hogy egy oldal mentésekor akkor se vesszenek el az ilyen elemek
 * beállításai, ha a kiegészítő éppen nincs telepítve; megjeleníteni csak a kiegészítő tudja őket.
 */
final class ProBlocks
{
    public const SCHEMA = [
        'booking' => [
            'view' => ['enum', ['wizard', 'calendar']], 'services' => ['string', 200], 'staff' => ['enum', ['', 'show', 'hide']],
            'style' => ['enum', ['card', 'flat', 'dark']], 'title' => ['string', 120], 'weekStart' => ['enum', ['mon', 'sun']], 'empty' => ['string', 200],
            'accent' => ['color'], 'bg' => ['color'], 'fg' => ['color'],
        ],
        'kbsearch' => [
            'title' => ['string', 160], 'sub' => ['string', 300], 'placeholder' => ['string', 80], 'style' => ['enum', ['hero', 'plain', 'card']],
            'align' => ['enum', ['center', 'left']], 'bg' => ['color'], 'fg' => ['color'], 'accent' => ['color'],
        ],
        'kbcats' => [
            'style' => ['enum', ['cards', 'boxes', 'list']], 'columns' => ['int', [1, 4], 3], 'parent' => ['int', [0, 2147483647]],
            'docs' => ['int', [0, 10], 5], 'showCount' => ['bool'], 'accent' => ['color'],
        ],
        'kbdocs' => [
            'mode' => ['enum', ['category', 'recent', 'all']], 'category' => ['int', [0, 2147483647]], 'count' => ['int', [1, 50], 8],
            'title' => ['string', 120], 'excerpt' => ['bool'], 'accent' => ['color'],
        ],
        'shoplist' => [
            'source' => ['enum', ['all', 'cat', 'featured', 'sale', 'new', 'ids']], 'cat' => ['int', [0, 2147483647]], 'ids' => ['string', 400],
            'sort' => ['enum', ['default', 'new', 'price-asc', 'price-desc', 'name']], 'count' => ['int', [1, 48], 8],
            'columns' => ['int', [1, 5], 4], 'style' => ['enum', ['cards', 'minimal', 'list']], 'showDesc' => ['bool'], 'instock' => ['bool'],
            'title' => ['string', 120], 'more' => ['string', 60], 'accent' => ['color'],
        ],
        'shopcart' => [
            'icon' => ['enum', ['cart', 'bag', 'basket']], 'label' => ['string', 40], 'size' => ['enum', ['s', 'm', 'l']],
            'align' => ['enum', ['left', 'center', 'right']], 'color' => ['color'], 'badge' => ['color'],
        ],
        'shopcats' => [
            'parent' => ['int', [0, 2147483647]], 'style' => ['enum', ['tiles', 'list', 'chips']], 'columns' => ['int', [1, 6], 4],
            'showCount' => ['bool'], 'hideEmpty' => ['bool'], 'accent' => ['color'],
        ],
    ];
}
