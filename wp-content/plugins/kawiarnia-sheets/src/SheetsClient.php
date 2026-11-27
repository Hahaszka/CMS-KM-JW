<?php
namespace Kawiarnia\Sheets;

use Google\Client;
use Google\Service\Sheets;
use Google\Service\Sheets\ValueRange;

defined( 'ABSPATH' ) || exit;

final class SheetsClient implements SheetsGateway {
    private Sheets $service;
    private string $spreadsheet_id;

    public function __construct() {
        if ( ! class_exists( Client::class ) || ! class_exists( Sheets::class ) ) {
            throw new \RuntimeException( 'Brak bibliotek Google API. Uruchom composer install w katalogu pluginu.' );
        }

        if ( ! defined( 'KAWIARNIA_SHEETS_KEY_FILE' ) || ! is_readable( KAWIARNIA_SHEETS_KEY_FILE ) ) {
            throw new \RuntimeException( 'Brak czytelnego pliku klucza konta serwisowego poza katalogiem publicznym.' );
        }

        $key_file = realpath( KAWIARNIA_SHEETS_KEY_FILE );
        $document_root = realpath( ABSPATH );

        if ( ! $key_file || ( $document_root && str_starts_with( $key_file, trailingslashit( $document_root ) ) ) ) {
            throw new \RuntimeException( 'Plik klucza musi znajdować się poza katalogiem publicznym WordPressa.' );
        }

        $this->spreadsheet_id = Settings::get( 'spreadsheet_id' );
        if ( '' === $this->spreadsheet_id ) {
            throw new \RuntimeException( 'Nie ustawiono ID arkusza Google.' );
        }

        $client = new Client();
        $client->setAuthConfig( $key_file );
        $client->setScopes( [ Sheets::SPREADSHEETS ] );
        $this->service = new Sheets( $client );
    }

    public function title(): string {
        return (string) $this->service->spreadsheets->get( $this->spreadsheet_id )->getProperties()->getTitle();
    }

    public function append( string $range, array $row ): void {
        $body = new ValueRange( [ 'values' => [ $row ] ] );
        $this->service->spreadsheets_values->append(
            $this->spreadsheet_id,
            $range,
            $body,
            [ 'valueInputOption' => 'USER_ENTERED' ]
        );
    }

    public function read( string $range ): array {
        return $this->service->spreadsheets_values->get( $this->spreadsheet_id, $range )->getValues() ?? [];
    }
}