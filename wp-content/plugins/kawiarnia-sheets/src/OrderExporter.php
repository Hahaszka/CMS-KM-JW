<?php
namespace Kawiarnia\Sheets;

defined( 'ABSPATH' ) || exit;

final class OrderExporter {
    public const HOOK = 'kawiarnia_sheets_export_order';
    public const GROUP = 'kawiarnia-sheets';
    private const EXPORTED_META = '_kawiarnia_sheets_exported';
    private const LOCK_META = '_kawiarnia_sheets_export_lock';
    private \Closure $sheets_factory;

    public function __construct( \Closure $sheets_factory ) {
        $this->sheets_factory = $sheets_factory;
    }

    public function init(): void {
        add_action( 'woocommerce_order_status_changed', [ $this, 'queue' ], 10, 3 );
        add_action( self::HOOK, [ $this, 'export' ], 10, 1 );
    }

    public function queue( int $order_id, string $from, string $to ): void {
        if ( ! in_array( $to, [ 'processing', 'completed' ], true ) || ! function_exists( 'as_enqueue_async_action' ) ) {
            return;
        }

        as_enqueue_async_action( self::HOOK, [ $order_id ], self::GROUP, true );
    }

    public function export( int $order_id ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order || $order->get_meta( self::EXPORTED_META ) ) {
            return;
        }

        $lock_time = (int) $order->get_meta( self::LOCK_META );
        if ( $lock_time && $lock_time > time() - 15 * MINUTE_IN_SECONDS ) {
            return;
        }

        $order->update_meta_data( self::LOCK_META, time() );
        $order->save();

        try {
            if ( $order->get_meta( self::EXPORTED_META ) ) {
                $order->delete_meta_data( self::LOCK_META );
                $order->save();
                return;
            }

            $items = [];
            foreach ( $order->get_items() as $item ) {
                $items[] = $item->get_name() . ' x ' . $item->get_quantity();
            }

            $created = $order->get_date_created();
            $row = [
                $order->get_order_number(),
                $created ? $created->date( 'Y-m-d H:i' ) : '',
                $order->get_billing_city(),
                implode( ', ', $items ),
                $order->get_total(),
                wc_get_order_status_name( $order->get_status() ),
            ];

            $sheets = ( $this->sheets_factory )();
            $order_number = (string) $order->get_order_number();
            $existing_orders = $sheets->read( 'Zamowienia!A2:A' );

            foreach ( $existing_orders as $existing_order ) {
                if ( isset( $existing_order[0] ) && (string) $existing_order[0] === $order_number ) {
                    $order->update_meta_data( self::EXPORTED_META, time() );
                    $order->delete_meta_data( self::LOCK_META );
                    $order->save();
                    return;
                }
            }

            $sheets->append( 'Zamowienia!A:F', $row );
            $order->update_meta_data( self::EXPORTED_META, time() );
            $order->delete_meta_data( self::LOCK_META );
            $order->save();
        } catch ( \Throwable $exception ) {
            $order->delete_meta_data( self::LOCK_META );
            try {
                $order->save();
            } catch ( \Throwable $save_exception ) {
                wc_get_logger()->error( $save_exception->getMessage(), [ 'source' => self::GROUP ] );
            }

            wc_get_logger()->error( $exception->getMessage(), [ 'source' => self::GROUP ] );

            try {
                $order->add_order_note( 'Eksport do Arkusza Google nie powiódł się: ' . $exception->getMessage() );
            } catch ( \Throwable $note_exception ) {
                wc_get_logger()->error( $note_exception->getMessage(), [ 'source' => self::GROUP ] );
            }

            throw $exception;
        }
    }
}