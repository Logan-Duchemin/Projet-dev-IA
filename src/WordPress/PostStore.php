<?php
/**
 * Stockage des articles dans WordPress.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

use MarkdownGitPublisher\Core\Article;
use MarkdownGitPublisher\Core\ArticleStore;
use MarkdownGitPublisher\Core\Problem;

/**
 * Crée, met à jour et met à la corbeille des articles (type `post`).
 *
 * Un article est relié à son fichier par la métadonnée mdgitpub_source_path
 * (décision 0005) ; mdgitpub_source_sha garde la version importée.
 */
final class PostStore implements ArticleStore {

	public const META_PATH = 'mdgitpub_source_path';
	public const META_SHA  = 'mdgitpub_source_sha';

	/**
	 * Crée le stockage.
	 *
	 * @param int $default_author Identifiant de l'auteur par défaut (0 : aucun).
	 */
	public function __construct( private readonly int $default_author ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function known_articles(): array {
		$ids = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- tous les articles importés sont nécessaires au calcul du plan.
				'fields'         => 'ids',
				'meta_key'       => self::META_PATH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- seul moyen de retrouver les articles importés.
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$known = array();
		foreach ( $ids as $id ) {
			$path = (string) get_post_meta( (int) $id, self::META_PATH, true );
			if ( '' !== $path && ! isset( $known[ $path ] ) ) {
				$known[ $path ] = array(
					'id'  => (int) $id,
					'sha' => (string) get_post_meta( (int) $id, self::META_SHA, true ),
				);
			}
		}

		return $known;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Article $article Article lu.
	 * @param string  $sha     SHA Git.
	 */
	public function create( Article $article, string $sha ): array {
		return $this->save( null, $article, $sha );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int     $id      Identifiant de l'article.
	 * @param Article $article Article lu.
	 * @param string  $sha     SHA Git.
	 */
	public function update( int $id, Article $article, string $sha ): array {
		return $this->save( $id, $article, $sha );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Identifiant de l'article.
	 * @throws \RuntimeException Si WordPress refuse.
	 */
	public function trash( int $id ): void {
		if ( ! wp_trash_post( $id ) ) {
			throw new \RuntimeException( 'WordPress could not move the post to the trash.' );
		}
	}

	/**
	 * Enregistre un article.
	 *
	 * @param int|null $id      Identifiant de l'article existant, ou null.
	 * @param Article  $article Article lu.
	 * @param string   $sha     SHA Git.
	 * @return Problem[] Avertissements.
	 * @throws \RuntimeException Si WordPress refuse l'enregistrement.
	 */
	private function save( ?int $id, Article $article, string $sha ): array {
		$warnings = array();

		/**
		 * Filtre les valeurs lues dans le fichier, avant l'enregistrement.
		 *
		 * @param array<string, mixed> $data    Valeurs de l'article (title, status, date, slug, categories, tags, excerpt, template, author, content).
		 * @param Article              $article Article lu, non modifiable.
		 */
		$data = apply_filters( 'mdgitpub_article_data', get_object_vars( $article ), $article );
		$data = is_array( $data ) ? $data : get_object_vars( $article );

		$post = array(
			'post_type'     => 'post',
			// Les auteurs du dépôt n'ont pas de compte WordPress : aucune balise dans le titre ni dans l'extrait,
			// que beaucoup de thèmes affichent sans les échapper.
			'post_title'    => wp_strip_all_tags( (string) ( $data['title'] ?? '' ) ),
			'post_content'  => wp_kses_post( (string) ( $data['content'] ?? '' ) ),
			'post_status'   => Article::STATUS_PUBLISH === ( $data['status'] ?? null ) ? 'publish' : 'draft',
			'post_excerpt'  => wp_strip_all_tags( (string) ( $data['excerpt'] ?? '' ) ),
			'post_author'   => $this->author( $article->source_path, $data['author'] ?? null, $warnings ),
			'post_category' => $this->category_ids( (array) ( $data['categories'] ?? array() ) ),
			'tags_input'    => array_values( array_map( 'strval', (array) ( $data['tags'] ?? array() ) ) ),
			'meta_input'    => array(
				self::META_PATH => $article->source_path,
				self::META_SHA  => $sha,
			),
		);

		if ( null !== $id ) {
			$post['ID'] = $id;
		}

		if ( ! empty( $data['slug'] ) ) {
			$post['post_name'] = sanitize_title( (string) $data['slug'] );
		}

		if ( ! empty( $data['date'] ) ) {
			// La date du fichier est l'heure locale du site.
			$post['post_date']     = (string) $data['date'];
			$post['post_date_gmt'] = get_gmt_from_date( (string) $data['date'] );
			$post['edit_date']     = true;
		}

		$template = $this->template( $id, $article->source_path, $data['template'] ?? null, $warnings );
		if ( null !== $template ) {
			$post['page_template'] = $template;
		}

		/**
		 * Filtre les données passées à wp_insert_post() ou wp_update_post().
		 *
		 * @param array<string, mixed> $post    Données de l'article WordPress.
		 * @param Article              $article Article lu.
		 * @param int|null             $id      Identifiant de l'article existant, ou null pour une création.
		 */
		$post = (array) apply_filters( 'mdgitpub_post_data', $post, $article, $id );

		// wp_insert_post() et wp_update_post() attendent des données échappées par wp_slash().
		$result = null === $id
			? wp_insert_post( wp_slash( $post ), true )
			: wp_update_post( wp_slash( $post ), true );

		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( $result->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- message noté dans le rapport, échappé à l'affichage.
		}

		return $warnings;
	}

	/**
	 * Auteur de l'article : l'identifiant du front matter s'il existe, sinon
	 * l'auteur par défaut.
	 *
	 * @param string    $path     Chemin du fichier.
	 * @param mixed     $login    Identifiant demandé.
	 * @param Problem[] $warnings Avertissements à compléter.
	 * @return int
	 */
	private function author( string $path, mixed $login, array &$warnings ): int {
		if ( is_string( $login ) && '' !== $login ) {
			$user = get_user_by( 'login', $login );
			if ( $user ) {
				return (int) $user->ID;
			}

			$warnings[] = new Problem(
				'author_unknown',
				sprintf( '%s: author "%s" does not exist, the default author was used.', $path, $login ),
				array(
					'path'   => $path,
					'author' => $login,
				)
			);
		}

		if ( $this->default_author > 0 && get_userdata( $this->default_author ) ) {
			return $this->default_author;
		}

		return get_current_user_id();
	}

	/**
	 * Identifiants des catégories, créées si elles n'existent pas.
	 *
	 * @param array<mixed> $names Noms des catégories.
	 * @return int[]
	 */
	private function category_ids( array $names ): array {
		$ids = array();
		foreach ( $names as $name ) {
			$name = trim( (string) $name );
			if ( '' === $name ) {
				continue;
			}

			$term = term_exists( $name, 'category' );
			if ( ! $term ) {
				$term = wp_insert_term( $name, 'category' );
			}

			if ( is_array( $term ) && isset( $term['term_id'] ) ) {
				$ids[] = (int) $term['term_id'];
			}
		}

		if ( array() === $ids ) {
			$ids[] = (int) get_option( 'default_category' );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Modèle de l'article : celui du front matter s'il existe dans le thème.
	 *
	 * @param int|null  $id       Identifiant de l'article existant, ou null.
	 * @param string    $path     Chemin du fichier.
	 * @param mixed     $template Modèle demandé.
	 * @param Problem[] $warnings Avertissements à compléter.
	 * @return string|null Modèle à enregistrer, ou null pour ne rien changer.
	 */
	private function template( ?int $id, string $path, mixed $template, array &$warnings ): ?string {
		if ( is_string( $template ) && '' !== $template ) {
			$available = wp_get_theme()->get_page_templates( null, 'post' );
			if ( isset( $available[ $template ] ) ) {
				return $template;
			}

			$warnings[] = new Problem(
				'template_unavailable',
				sprintf( '%s: template "%s" is not available in the active theme, the default template was used.', $path, $template ),
				array(
					'path'     => $path,
					'template' => $template,
				)
			);
		}

		// Le dépôt l'emporte : un modèle retiré du front matter est retiré de l'article.
		if ( null !== $id ) {
			$current = get_post_meta( $id, '_wp_page_template', true );
			if ( '' !== $current && 'default' !== $current ) {
				return 'default';
			}
		}

		return null;
	}
}
