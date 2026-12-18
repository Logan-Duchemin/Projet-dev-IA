<?php
/**
 * Page « Réglages > Markdown Git Publisher ».
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

use MarkdownGitPublisher\Core\Problem;

/**
 * Formulaire des réglages, bouton « Synchroniser maintenant » et dernier
 * rapport. Réservé aux utilisateurs qui ont le droit manage_options.
 */
final class SettingsPage {

	public const SLUG        = 'markdown-git-publisher';
	public const GROUP       = 'mdgitpub';
	public const SYNC_ACTION = 'mdgitpub_sync';

	/**
	 * Crée la page.
	 *
	 * @param Settings    $settings Réglages.
	 * @param TokenVault  $vault    Coffre du jeton.
	 * @param SyncService $sync     Service de synchronisation.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly TokenVault $vault,
		private readonly SyncService $sync,
	) {
	}

	/**
	 * Ajoute la page au menu « Réglages ».
	 */
	public function add_page(): void {
		add_options_page(
			__( 'Markdown Git Publisher', 'markdown-git-publisher' ),
			__( 'Markdown Git Publisher', 'markdown-git-publisher' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Adresse de la page.
	 *
	 * @param array<string, string> $args Paramètres à ajouter.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Déclare l'option, les sections et les champs (API des réglages).
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->settings, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'mdgitpub_repository', __( 'Repository', 'markdown-git-publisher' ), '__return_null', self::SLUG );
		add_settings_section( 'mdgitpub_publishing', __( 'Publishing', 'markdown-git-publisher' ), '__return_null', self::SLUG );
		add_settings_section( 'mdgitpub_webhook', __( 'Webhook', 'markdown-git-publisher' ), array( $this, 'render_webhook_section' ), self::SLUG );

		$this->field( 'repository', __( 'Repository', 'markdown-git-publisher' ), 'mdgitpub_repository', array( $this, 'render_repository' ) );
		$this->field( 'branch', __( 'Branch', 'markdown-git-publisher' ), 'mdgitpub_repository', array( $this, 'render_branch' ) );
		$this->field( 'folder', __( 'Posts folder', 'markdown-git-publisher' ), 'mdgitpub_repository', array( $this, 'render_folder' ) );
		$this->field( 'token', __( 'Access token', 'markdown-git-publisher' ), 'mdgitpub_repository', array( $this, 'render_token' ) );
		$this->field( 'default_author', __( 'Default author', 'markdown-git-publisher' ), 'mdgitpub_publishing', array( $this, 'render_default_author' ) );
		$this->field( 'webhook_url', __( 'Payload URL', 'markdown-git-publisher' ), 'mdgitpub_webhook', array( $this, 'render_webhook_url' ) );
		$this->field( 'webhook_secret', __( 'Webhook secret', 'markdown-git-publisher' ), 'mdgitpub_webhook', array( $this, 'render_webhook_secret' ) );
	}

	/**
	 * Traite le bouton « Synchroniser maintenant » (admin-post.php).
	 */
	public function handle_sync(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'markdown-git-publisher' ), 403 );
		}

		check_admin_referer( self::SYNC_ACTION );

		$result = $this->sync->run( 'manual' );

		wp_safe_redirect( self::url( array( 'mdgitpub_result' => $result['status'] ) ) );
		exit;
	}

	/**
	 * Affiche la page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php $this->render_result_notice(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::SLUG );
				submit_button();
				?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Synchronization', 'markdown-git-publisher' ); ?></h2>
			<p id="mdgitpub-sync-description">
				<?php esc_html_e( 'Reads the repository and creates, updates or trashes posts. Files whose content has not changed since the last import are skipped. The repository always wins: a change made in WordPress to an imported post is lost when its file changes.', 'markdown-git-publisher' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SYNC_ACTION ); ?>">
				<?php wp_nonce_field( self::SYNC_ACTION ); ?>
				<?php
				submit_button(
					__( 'Synchronize now', 'markdown-git-publisher' ),
					'secondary',
					'mdgitpub-sync',
					false,
					$this->settings->is_configured()
						? array( 'aria-describedby' => 'mdgitpub-sync-description' )
						: array(
							'disabled'         => 'disabled',
							'aria-describedby' => 'mdgitpub-sync-description',
						)
				);
				?>
			</form>

			<?php $this->render_last_report(); ?>
		</div>
		<?php
	}

	/**
	 * Champ « Dépôt ».
	 */
	public function render_repository(): void {
		$this->text_input(
			'repository',
			$this->settings->get()['repository'],
			__( 'Written as owner/name, for example octocat/my-blog. The GitHub address of the repository is accepted too.', 'markdown-git-publisher' ),
			'octocat/my-blog'
		);
	}

	/**
	 * Champ « Branche ».
	 */
	public function render_branch(): void {
		$this->text_input( 'branch', $this->settings->get()['branch'], __( 'Branch to publish. Default: main.', 'markdown-git-publisher' ), 'main' );
	}

	/**
	 * Champ « Dossier des articles ».
	 */
	public function render_folder(): void {
		$this->text_input(
			'folder',
			$this->settings->get()['folder'],
			__( 'Folder containing the .md files, subfolders included. Leave empty to use the whole repository.', 'markdown-git-publisher' ),
			'articles'
		);
	}

	/**
	 * Champ « Jeton d'accès ». Le jeton n'est jamais réaffiché.
	 */
	public function render_token(): void {
		$id = 'mdgitpub-token';

		if ( $this->vault->uses_constant() ) {
			printf(
				'<input type="password" id="%1$s" class="regular-text" value="" disabled aria-describedby="%1$s-description"><p class="description" id="%1$s-description">%2$s</p>',
				esc_attr( $id ),
				esc_html__( 'The token is defined by the MDGITPUB_GITHUB_TOKEN constant in wp-config.php.', 'markdown-git-publisher' )
			);
			return;
		}

		$stored = $this->vault->has_stored_token();
		if ( $stored && ! $this->vault->has_token() ) {
			$status = __( 'A token is saved but can no longer be read (the keys in wp-config.php have changed). Enter it again.', 'markdown-git-publisher' );
		} elseif ( $stored ) {
			$status = __( 'A token is saved. Leave the field empty to keep it.', 'markdown-git-publisher' );
		} else {
			$status = __( 'No token saved. Required for a private repository; it also raises the GitHub rate limit.', 'markdown-git-publisher' );
		}

		printf(
			'<input type="password" id="%1$s" name="%2$s[token]" class="regular-text" value="" autocomplete="off" spellcheck="false" aria-describedby="%1$s-description">',
			esc_attr( $id ),
			esc_attr( Settings::OPTION )
		);
		printf(
			'<p class="description" id="%1$s-description">%2$s %3$s</p>',
			esc_attr( $id ),
			esc_html( $status ),
			esc_html__( 'Use a fine-grained personal access token limited to this repository, with the "Contents: read" permission only.', 'markdown-git-publisher' )
		);

		if ( $stored ) {
			printf(
				'<p><label><input type="checkbox" name="%1$s[token_delete]" value="1"> %2$s</label></p>',
				esc_attr( Settings::OPTION ),
				esc_html__( 'Delete the saved token', 'markdown-git-publisher' )
			);
		}
	}

	/**
	 * Champ « Auteur par défaut ».
	 */
	public function render_default_author(): void {
		$id       = 'mdgitpub-default_author';
		$selected = $this->settings->get()['default_author'];

		wp_dropdown_users(
			array(
				'name'       => Settings::OPTION . '[default_author]',
				'id'         => $id,
				'selected'   => $selected > 0 ? $selected : get_current_user_id(),
				'capability' => array( 'edit_posts' ),
			)
		);
		printf(
			'<p class="description" id="%1$s-description">%2$s</p>',
			esc_attr( $id ),
			esc_html__( 'Author of the imported posts, unless the front matter names an existing user in its "author" field.', 'markdown-git-publisher' )
		);
	}

	/**
	 * Explication de la section « Webhook ».
	 */
	public function render_webhook_section(): void {
		printf(
			'<p>%s</p>',
			esc_html__( 'In GitHub, open the repository settings, then Webhooks > Add webhook. Use the values below, choose the content type application/json and the "Just the push event" option.', 'markdown-git-publisher' )
		);
	}

	/**
	 * Adresse du webhook, en lecture seule.
	 */
	public function render_webhook_url(): void {
		printf(
			'<input type="text" id="mdgitpub-webhook_url" class="large-text code" value="%1$s" readonly aria-describedby="mdgitpub-webhook_url-description"><p class="description" id="mdgitpub-webhook_url-description">%2$s</p>',
			esc_attr( WebhookController::url() ),
			esc_html__( 'Copy this address into the "Payload URL" field of the GitHub webhook. The site must be reachable from the internet.', 'markdown-git-publisher' )
		);
	}

	/**
	 * Champ « Secret du webhook ».
	 */
	public function render_webhook_secret(): void {
		$secret = $this->settings->get()['webhook_secret'];

		$this->text_input(
			'webhook_secret',
			'' !== $secret ? $secret : wp_generate_password( 40, false ),
			__( 'Copy this value into the "Secret" field of the GitHub webhook. A random value is suggested; it is saved with the settings.', 'markdown-git-publisher' )
		);
	}

	/**
	 * Déclare un champ, relié à son libellé.
	 *
	 * @param string   $key      Clé du réglage.
	 * @param string   $label    Libellé.
	 * @param string   $section  Section.
	 * @param callable $callback Affichage.
	 */
	private function field( string $key, string $label, string $section, callable $callback ): void {
		add_settings_field( 'mdgitpub_' . $key, $label, $callback, self::SLUG, $section, array( 'label_for' => 'mdgitpub-' . $key ) );
	}

	/**
	 * Affiche un champ texte et sa description.
	 *
	 * @param string $key         Clé du réglage.
	 * @param string $value       Valeur actuelle.
	 * @param string $description Description.
	 * @param string $placeholder Exemple affiché dans le champ vide.
	 */
	private function text_input( string $key, string $value, string $description, string $placeholder = '' ): void {
		$id = 'mdgitpub-' . $key;

		printf(
			'<input type="text" id="%1$s" name="%2$s[%3$s]" value="%4$s" placeholder="%5$s" class="regular-text" spellcheck="false" aria-describedby="%1$s-description"><p class="description" id="%1$s-description">%6$s</p>',
			esc_attr( $id ),
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			esc_attr( $value ),
			esc_attr( $placeholder ),
			esc_html( $description )
		);
	}

	/**
	 * Message affiché après le bouton « Synchroniser maintenant ».
	 */
	private function render_result_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- simple affichage du résultat après redirection, aucune action.
		$result = isset( $_GET['mdgitpub_result'] ) ? sanitize_key( wp_unslash( $_GET['mdgitpub_result'] ) ) : '';

		$notices = array(
			SyncService::STATUS_DONE           => array( 'info', __( 'Synchronization finished. See the report below.', 'markdown-git-publisher' ) ),
			SyncService::STATUS_LOCKED         => array( 'warning', __( 'A synchronization is already running. Try again in a few moments.', 'markdown-git-publisher' ) ),
			SyncService::STATUS_NOT_CONFIGURED => array( 'error', __( 'Enter the repository before synchronizing.', 'markdown-git-publisher' ) ),
		);

		if ( isset( $notices[ $result ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $notices[ $result ][0] ),
				esc_html( $notices[ $result ][1] )
			);
		}
	}

	/**
	 * Dernier rapport de synchronisation.
	 */
	private function render_last_report(): void {
		echo '<h2>' . esc_html__( 'Last synchronization', 'markdown-git-publisher' ) . '</h2>';

		$last = $this->sync->last_report();
		if ( null === $last ) {
			echo '<p>' . esc_html__( 'No synchronization yet.', 'markdown-git-publisher' ) . '</p>';
			return;
		}

		$report  = $last['report'];
		$trigger = 'webhook' === $last['trigger']
			? __( 'by the GitHub webhook', 'markdown-git-publisher' )
			: __( 'by the "Synchronize now" button', 'markdown-git-publisher' );

		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: what started the synchronization. */
					__( 'On %1$s, %2$s.', 'markdown-git-publisher' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last['time'] ),
					$trigger
				)
			)
		);

		$fatal = $report->fatal_error();
		if ( null !== $fatal ) {
			printf(
				'<div class="notice notice-error inline"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'The synchronization stopped:', 'markdown-git-publisher' ),
				esc_html( Messages::problem( $fatal ) )
			);
		}

		$counts = array(
			array( __( 'Created', 'markdown-git-publisher' ), $report->created() ),
			array( __( 'Updated', 'markdown-git-publisher' ), $report->updated() ),
			array( __( 'Moved to the trash', 'markdown-git-publisher' ), $report->trashed() ),
		);

		echo '<table class="widefat striped" style="max-width:40em"><tbody>';
		foreach ( $counts as [ $label, $paths ] ) {
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $label ), esc_html( number_format_i18n( count( $paths ) ) ) );
		}
		printf(
			'<tr><th scope="row">%1$s</th><td>%2$s</td></tr><tr><th scope="row">%3$s</th><td>%4$s</td></tr>',
			esc_html__( 'Unchanged', 'markdown-git-publisher' ),
			esc_html( number_format_i18n( $report->unchanged() ) ),
			esc_html__( 'Skipped because of an error', 'markdown-git-publisher' ),
			esc_html( number_format_i18n( count( $report->errors() ) ) )
		);
		echo '</tbody></table>';

		$this->render_problems( __( 'Errors', 'markdown-git-publisher' ), array_values( $report->errors() ) );
		$this->render_problems( __( 'Warnings', 'markdown-git-publisher' ), $report->warnings() );

		foreach ( $counts as [ $label, $paths ] ) {
			if ( array() === $paths ) {
				continue;
			}

			printf( '<details><summary>%1$s (%2$s)</summary><ul>', esc_html( $label ), esc_html( number_format_i18n( count( $paths ) ) ) );
			foreach ( $paths as $path ) {
				printf( '<li><code>%s</code></li>', esc_html( $path ) );
			}
			echo '</ul></details>';
		}
	}

	/**
	 * Liste de problèmes.
	 *
	 * @param string    $title    Titre de la liste.
	 * @param Problem[] $problems Problèmes.
	 */
	private function render_problems( string $title, array $problems ): void {
		if ( array() === $problems ) {
			return;
		}

		printf( '<h3>%s</h3><ul class="ul-disc">', esc_html( $title ) );
		foreach ( $problems as $problem ) {
			printf( '<li>%s</li>', esc_html( Messages::problem( $problem ) ) );
		}
		echo '</ul>';
	}
}
