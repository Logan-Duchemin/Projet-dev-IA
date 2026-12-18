<?php
/**
 * Lecture d'un dépôt GitHub par l'API REST.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Source;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- ces messages ne sont pas du HTML : ils vont dans le rapport, échappé par l'adaptateur WordPress à l'affichage (voir SettingsPage).

/**
 * Dépôt GitHub lu avec un jeton fin (facultatif pour un dépôt public).
 *
 * @see https://docs.github.com/en/rest/git/trees
 * @see https://docs.github.com/en/rest/git/blobs
 */
final class GitHubSource implements RepositorySource {

	public const API_URL     = 'https://api.github.com';
	public const API_VERSION = '2026-03-10';
	public const USER_AGENT  = 'markdown-git-publisher';

	/**
	 * Crée la source.
	 *
	 * @param HttpClient  $http   Client HTTP.
	 * @param string      $owner  Propriétaire du dépôt.
	 * @param string      $repo   Nom du dépôt.
	 * @param string      $branch Branche à lire.
	 * @param string|null $token  Jeton d'accès, ou null pour un dépôt public.
	 */
	public function __construct(
		private readonly HttpClient $http,
		private readonly string $owner,
		private readonly string $repo,
		private readonly string $branch,
		private readonly ?string $token = null,
	) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws SourceException Si le dépôt ne peut pas être lu ou si la liste est incomplète.
	 */
	public function list_files(): array {
		$response = $this->request(
			'/git/trees/' . rawurlencode( $this->branch ) . '?recursive=1',
			'application/vnd.github+json'
		);

		$data = json_decode( $response->body, true );
		if ( ! is_array( $data ) || ! isset( $data['tree'] ) || ! is_array( $data['tree'] ) ) {
			throw new SourceException( 'unexpected_response', 'Unexpected response from GitHub while listing the repository files.' );
		}

		if ( ! empty( $data['truncated'] ) ) {
			throw new SourceException( 'tree_truncated', 'The repository has too many files to be read at once (GitHub truncated the list after 100,000 entries).' );
		}

		$files = array();
		foreach ( $data['tree'] as $entry ) {
			if ( is_array( $entry )
				&& 'blob' === ( $entry['type'] ?? null )
				&& is_string( $entry['path'] ?? null )
				&& is_string( $entry['sha'] ?? null )
			) {
				$files[ $entry['path'] ] = $entry['sha'];
			}
		}

		return $files;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $path Chemin du fichier (utilisé dans les messages d'erreur).
	 * @param string $sha  SHA Git du contenu.
	 * @throws SourceException Si le fichier ne peut pas être lu.
	 */
	public function read_file( string $path, string $sha ): string {
		if ( ! preg_match( '/\A[0-9a-f]{40,64}\z/', $sha ) ) {
			throw new SourceException(
				'invalid_sha',
				sprintf( '%s: invalid content identifier.', $path ),
				array( 'path' => $path )
			);
		}

		return $this->request( '/git/blobs/' . $sha, 'application/vnd.github.raw+json' )->body;
	}

	/**
	 * Envoie une requête à l'API et vérifie le code de réponse.
	 *
	 * @param string $endpoint Chemin après /repos/{owner}/{repo}.
	 * @param string $accept   Type de contenu attendu.
	 * @return HttpResponse Réponse 200.
	 * @throws SourceException Si la réponse n'est pas un succès.
	 */
	private function request( string $endpoint, string $accept ): HttpResponse {
		$url = sprintf(
			'%s/repos/%s/%s%s',
			self::API_URL,
			rawurlencode( $this->owner ),
			rawurlencode( $this->repo ),
			$endpoint
		);

		$headers = array(
			'Accept'               => $accept,
			'User-Agent'           => self::USER_AGENT,
			'X-GitHub-Api-Version' => self::API_VERSION,
		);
		if ( null !== $this->token && '' !== $this->token ) {
			$headers['Authorization'] = 'Bearer ' . $this->token;
		}

		$response = $this->http->get( $url, $headers );
		if ( 200 !== $response->status ) {
			throw $this->error( $response );
		}

		return $response;
	}

	/**
	 * Erreur claire pour une réponse en erreur. Ne contient jamais le jeton.
	 *
	 * @param HttpResponse $response Réponse en erreur.
	 * @return SourceException
	 */
	private function error( HttpResponse $response ): SourceException {
		$repository = $this->owner . '/' . $this->repo;
		$has_token  = null !== $this->token && '' !== $this->token;

		if ( 429 === $response->status
			|| ( 403 === $response->status && '0' === $response->header( 'x-ratelimit-remaining' ) )
			|| ( 403 === $response->status && null !== $response->header( 'retry-after' ) )
		) {
			$retry_after = $response->header( 'retry-after' );
			$reset       = $response->header( 'x-ratelimit-reset' );
			$params      = array(
				'retry_after' => null !== $retry_after && ctype_digit( $retry_after ) ? (int) $retry_after : null,
				'reset'       => null !== $reset && ctype_digit( $reset ) ? (int) $reset : null,
				'has_token'   => $has_token,
			);

			$message = 'GitHub API rate limit reached';
			if ( null !== $params['retry_after'] ) {
				$message .= sprintf( ', retry in %d second(s)', $params['retry_after'] );
			} elseif ( null !== $params['reset'] ) {
				$message .= sprintf( ', retry after %s UTC', gmdate( 'H:i', $params['reset'] ) );
			}
			$message .= $has_token ? '.' : '. An access token raises the limit from 60 to 5,000 requests per hour.';

			return new SourceException( 'rate_limited', $message, $params );
		}

		$params = array(
			'repository' => $repository,
			'branch'     => $this->branch,
			'status'     => $response->status,
			'has_token'  => $has_token,
		);

		return match ( $response->status ) {
			401     => new SourceException( 'token_rejected', 'GitHub rejected the token (invalid or expired).', $params ),
			403     => new SourceException(
				'access_denied',
				sprintf( 'GitHub denied access to the repository %s (check that the token has the "Contents: read" permission on it).', $repository ),
				$params
			),
			404     => new SourceException(
				$has_token ? 'not_found' : 'not_found_without_token',
				sprintf( 'Repository %s or branch "%s" not found', $repository, $this->branch )
					. ( $has_token ? ', or the token has no access to this repository.' : ' (a private repository requires an access token).' ),
				$params
			),
			409     => new SourceException( 'empty_repository', sprintf( 'The repository %s is empty.', $repository ), $params ),
			default => new SourceException( 'http_error', sprintf( 'Unexpected error from GitHub (HTTP status %d).', $response->status ), $params ),
		};
	}
}
