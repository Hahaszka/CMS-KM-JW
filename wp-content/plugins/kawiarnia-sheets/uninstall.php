<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'kawiarnia_sheets_import', null, 'kawiarnia-sheets' );
	as_unschedule_all_actions( 'kawiarnia_sheets_export_order', null, 'kawiarnia-sheets' );
}

delete_option( 'kawiarnia_sheets' );
delete_option( 'kawiarnia_sheets_last_import' );