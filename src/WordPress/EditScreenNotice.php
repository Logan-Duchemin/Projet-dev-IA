<?php
/**
 * Avertissement « géré par Git » sur l'écran de modification (décision 0005).
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

/**
 * Prévient qu'un article importé sera écrasé au prochain changement de son
 * fichier. Éditeur de blocs : API JavaScript core/notices. Éditeur classique :
 * notice d'administration.
 */
final class EditScreenNotice {

	/**
	 * Crée l'avertissement.
	 *
	 * @param Settings $settings Réglages.
	 */
	public function __construct( private readonly Settings $settings ) {
	}

	/**
	 * Éditeur de blocs (hook enqueue_block_editor_assets).
	 */
	public function enqueue_block_editor_notice(): void {
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! use_block_editor_for_post( $post ) ) {
			return;
		}

		$message = $this->message( $post );
		if ( null === $message ) {
			return;
		}

		wp_register_script( 'mdgitpub-edit-notice', false, array( 'wp-data', 'wp-notices' ), MDGITPUB_VERSION, true );
		wp_enqueue_script( 'mdgitpub-edit-notice' );
		wp_add_inline_script(
			'mdgitpub-edit-notice',
			sprintf(
				'wp.data.dispatch( "core/notices" ).createWarningNotice( %s, { id: "mdgitpub-managed-by-git", isDismissible: false } );',
				wp_json_encode( $message )
			)
		);
	}

	/**
	 * Éditeur classique (hook admin_notices).
	 */
	public function render_classic_notice(): void {
		$screen = get_current_screen();
		$post   = get_post();
		if ( null === $screen || 'post' !== $screen->base || ! $post instanceof \WP_Post || use_block_editor_for_post( $post ) ) {
			return;
		}

		$message = $this->message( $post );
		if ( null !== $message ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * Texte de l'avertissement, ou null si l'article n'est pas importé.
	 *
	 * @param \WP_Post $post Article.
	 * @return string|null
	 */
	private function message( \WP_Post $post ): ?string {
		$path = (string) get_post_meta( $post->ID, PostStore::META_PATH, true );
		if ( '' === $path ) {
			return null;
		}

		return sprintf(
			/* translators: 1: file path in the repository, 2: repository, as owner/name. */
			__( 'This post is managed by Git: it is imported from the file %1$s of the repository %2$s. Changes made here will be overwritten the next time this file changes in the repository.', 'markdown-git-publisher' ),
			$path,
			$this->settings->get()['repository']
		);
	}
}
