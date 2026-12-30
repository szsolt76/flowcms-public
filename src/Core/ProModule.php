<?php
declare(strict_types=1);

namespace Flow\Core;

use Flow\Content\BlockRenderer;
use Flow\Database\Connection;

/** A Pro kiegészítő (pro/ mappa) kapcsolódási pontjai. Változáskor a Pro::API értékét is emelni kell. */
interface ProModule
{
    /** Minden kérés elején, a nyelvek betöltése után. */
    public function boot(Connection $db, Settings $settings): void;

    public function registerBlocks(BlockRenderer $renderer, Connection $db, bool $editor): void;

    public function adminRoutes(App $app, Router $router, string $admin, \Closure $guard): void;

    /** @param \Closure():\Flow\Content\StaticCache $cache a kérésre érvényes statikus gyorsítótár */
    public function publicRoutes(App $app, Router $router, Request $request, string $lang, \Closure $cache): void;

    /** Időszakos teendők. @param array<string,mixed> $config @return list<string> üzenetek */
    public function tick(Connection $db, string $root, array $config): array;

    /** Licenc nélkül a tájékoztató oldal, különben null. @param string $type doc|product */
    public function contentGate(App $app, string $admin, string $type): ?Response;

    public function docsSearchable(): bool;

    /** @param array<string,mixed> $row */
    public function docPath(array $row): string;

    /** @return list<array<string,mixed>> */
    public function docCategories(): array;

    /** @param array<string,mixed> $item @return array<string,mixed> kbBase, kbCategories, productRef, productUrl */
    public function editorData(App $app, array $item): array;

    /** @return array<string,mixed> az elemek választólistái */
    public function blockOptions(App $app): array;

    public function headerCart(Connection $db): ?string;

    /** @return array<string,mixed>|null */
    public function shopSummary(Connection $db): ?array;
}
