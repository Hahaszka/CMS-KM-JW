<?php
namespace Kawiarnia\Sheets;

defined( 'ABSPATH' ) || exit;

final class StockImporter {
    public const HOOK = 'kawiarnia_sheets_import';
    public const GROUP = 'kawiarnia-sheets';
    public const REPORT_OPTION = 'kawiarnia_sheets_last_import';
    private \Closure $sheets_factory;

    public function __construct( \Closure $sheets_factory ) {
        $this->sheets_factory = $sheets_factory;
    }

    public function init(): void {
        add_action( 'init', [ $this, 'schedule' ] );
        add_action( self::HOOK, [ $this, 'import' ] );
    }

    public function schedule(): void {
        if ( ! Settings::connection_is_configured() || ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
            return;
        }

        if ( ! as_has_scheduled_action( self::HOOK, [], self::GROUP ) ) {
            as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, 15 * MINUTE_IN_SECONDS, self::HOOK, [], self::GROUP, true );
        }
    }

    public function import(): array {
        $report = [ 'time' => time(), 'updated' => 0, 'errors' => [] ];

        try {
            $rows = ( $this->sheets_factory )()->read( 'Produkty!A2:C' );
        } catch ( \Throwable $exception ) {
            $report['errors'][] = $exception->getMessage();
            $this->save_report( $report );
            wc_get_logger()->error( $exception->getMessage(), [ 'source' => self::GROUP ] );
            throw $exception;
        }

        foreach ( $rows as $index => $row ) {
            $values = array_pad( array_map( static fn( $value ) => trim( (string) $value ), $row ), 3, '' );
            [ $sku, $raw_price, $raw_stock ] = array_slice( $values, 0, 3 );
            $line = $index + 2;

            if ( '' === $sku ) {
                $report['errors'][] = "Wiersz {$line}: brak SKU.";
                continue;
            }

            $product_id = wc_get_product_id_by_sku( $sku );
            if ( ! $product_id ) {
                $report['errors'][] = "Wiersz {$line}: nie znaleziono produktu o SKU {$sku}.";
                continue;
            }

            $price = str_replace( [ ' ', ',' ], [ '', '.' ], $raw_price );
            if ( '' !== $price && ( ! is_numeric( $price ) || ! is_finite( (float) $price ) || (float) $price < 0 ) ) {
                $report['errors'][] = "Wiersz {$line}: niepoprawna cena {$raw_price}.";
                continue;
            }

            if ( '' !== $raw_stock && ! ctype_digit( $raw_stock ) ) {
                $report['errors'][] = "Wiersz {$line}: stan musi być nieujemną liczbą całkowitą.";
                continue;
            }

            $product = wc_get_product( $product_id );
            if ( ! $product ) {
                $report['errors'][] = "Wiersz {$line}: nie można otworzyć produktu o SKU {$sku}.";
                continue;
            }

            try {
                if ( '' !== $price ) {
                    $product->set_regular_price( wc_format_decimal( $price ) );
                }

                if ( '' !== $raw_stock ) {
                    $product->set_manage_stock( true );
                    $product->set_stock_quantity( (int) $raw_stock );
                }

                $product->save();
                $report['updated']++;
            } catch ( \Throwable $exception ) {
                $report['errors'][] = "Wiersz {$line}: {$exception->getMessage()}";
            }
        }

        $this->save_report( $report );

        return $report;
    }

    private function save_report( array $report ): void {
        update_option( self::REPORT_OPTION, $report, false );
    }
}