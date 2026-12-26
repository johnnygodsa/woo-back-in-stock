<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

foreach ( array( 'repository', 'settings', 'tokens', 'mailer', 'subscriptions', 'notifier', 'form', 'links', 'admin', 'privacy' ) as $wbis_class ) {
	require_once __DIR__ . '/class-' . $wbis_class . '.php';
}

final class Plugin {
	private static ?self $instance = null;

	public Repository $repository;
	public Settings $settings;
	public Tokens $tokens;
	public Mailer $mailer;
	public Subscriptions $subscriptions;
	public Notifier $notifier;
	public Form $form;
	public Admin $admin;
	public Privacy $privacy;

	private function __construct() {
		$this->repository    = new Repository();
		$this->settings      = new Settings();
		$this->tokens        = new Tokens();
		$this->mailer        = new Mailer( $this->settings, $this->tokens );
		$this->subscriptions = new Subscriptions( $this->repository, $this->settings, $this->tokens, $this->mailer );
		$this->notifier      = new Notifier( $this->repository, $this->mailer );
		$this->form          = new Form( $this->subscriptions, $this->settings );
		$this->admin         = new Admin( $this->repository, $this->settings );
		$this->privacy       = new Privacy( $this->repository );
		new Links( $this->subscriptions );
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'load_textdomain' ) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_woocommerce' ) );
			return;
		}

		if ( get_option( 'wbis_db_version' ) !== WBIS_VERSION ) {
			Repository::install();
		}
		self::$instance = new self();
	}

	public static function instance(): ?self {
		return self::$instance;
	}

	public static function load_textdomain(): void {
		load_plugin_textdomain( 'woo-back-in-stock', false, dirname( plugin_basename( WBIS_FILE ) ) . '/languages' );
	}

	public static function missing_woocommerce(): void {
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Back in Stock Notifier needs WooCommerce to be active.', 'woo-back-in-stock' )
		);
	}
}
