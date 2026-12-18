<?php
/**
 * Démarrage du plugin.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

/**
 * Crée les services et enregistre les hooks WordPress.
 */
final class Plugin {

	/**
	 * Instance unique.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Réglages.
	 *
	 * @var Settings
	 */
	public readonly Settings $settings;

	/**
	 * Service de synchronisation.
	 *
	 * @var SyncService
	 */
	public readonly SyncService $sync;

	/**
	 * Page de réglages.
	 *
	 * @var SettingsPage
	 */
	private readonly SettingsPage $page;

	/**
	 * Webhook GitHub.
	 *
	 * @var WebhookController
	 */
	private readonly WebhookController $webhook;

	/**
	 * Avertissement sur l'écran de modification.
	 *
	 * @var EditScreenNotice
	 */
	private readonly EditScreenNotice $notice;

	/**
	 * Crée les services.
	 */
	private function __construct() {
		$vault          = new TokenVault();
		$this->settings = new Settings( $vault );
		$this->sync     = new SyncService( $this->settings, $vault, new SyncLock() );
		$this->page     = new SettingsPage( $this->settings, $vault, $this->sync );
		$this->webhook  = new WebhookController( $this->settings, $this->sync );
		$this->notice   = new EditScreenNotice( $this->settings );
	}

	/**
	 * Instance unique du plugin.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Enregistre les hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this->page, 'add_page' ) );
		add_action( 'admin_init', array( $this->page, 'register_settings' ) );
		add_action( 'admin_post_' . SettingsPage::SYNC_ACTION, array( $this->page, 'handle_sync' ) );
		add_action( 'rest_api_init', array( $this->webhook, 'register_route' ) );
		add_action( 'enqueue_block_editor_assets', array( $this->notice, 'enqueue_block_editor_notice' ) );
		add_action( 'admin_notices', array( $this->notice, 'render_classic_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MDGITPUB_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Ajoute le lien « Réglages » dans la liste des extensions.
	 *
	 * @param string[] $links Liens existants.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( SettingsPage::url() ), esc_html__( 'Settings', 'markdown-git-publisher' ) )
		);

		return $links;
	}
}
