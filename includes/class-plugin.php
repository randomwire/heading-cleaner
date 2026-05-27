<?php
/**
 * Plugin bootstrap — wires the admin page and REST controller.
 */

namespace HeadingCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static ?Plugin $instance = null;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		( new Admin() )->register();
		( new RestController() )->register();
	}
}
