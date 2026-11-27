<?php
namespace Kawiarnia\Sheets;

defined( 'ABSPATH' ) || exit;

interface SheetsGateway {
    public function append( string $range, array $row ): void;

    public function read( string $range ): array;
}