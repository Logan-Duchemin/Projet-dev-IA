<?php
/**
 * Lancement d'une synchronisation dans WordPress.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

use MarkdownGitPublisher\Core\ArticleParser;
use MarkdownGitPublisher\Core\MarkdownConverter;
use MarkdownGitPublisher\Core\SyncPlanner;
use MarkdownGitPublisher\Core\SyncReport;
use MarkdownGitPublisher\Core\Synchronizer;
use MarkdownGitPublisher\Source\GitHubSource;
use MarkdownGitPublisher\Source\RepositorySource;

/**
 * Assemble la synchronisation, prend le verrou et garde le dernier rapport.
 * Utilisé par le bouton « Synchroniser maintenant » et par le webhook.
 */
final class SyncService {

	public const REPORT_OPTION = 'mdgitpub_last_report';

	public const STATUS_DONE           = 'done';
	public const STATUS_LOCKED         = 'locked';
	public const STATUS_NOT_CONFIGURED = 'not_configured';

	/**
	 * Crée le service.
	 *
	 * @param Settings   $settings Réglages.
	 * @param TokenVault $vault    Coffre du jeton.
	 * @param SyncLock   $lock     Verrou.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly TokenVault $vault,
		private readonly SyncLock $lock,
	) {
	}

	/**
	 * Lance une synchronisation.
	 *
	 * @param string $trigger Origine : `manual` ou `webhook`.
	 * @return array{status: string, report: SyncReport|null}
	 */
	public function run( string $trigger ): array {
		if ( ! $this->settings->is_configured() ) {
			return array(
				'status' => self::STATUS_NOT_CONFIGURED,
				'report' => null,
			);
		}

		if ( ! $this->lock->acquire() ) {
			return array(
				'status' => self::STATUS_LOCKED,
				'report' => null,
			);
		}

		try {
			$report = $this->synchronizer()->synchronize();
		} finally {
			$this->lock->release();
		}

		update_option(
			self::REPORT_OPTION,
			array(
				'time'    => time(),
				'trigger' => $trigger,
				'report'  => $report->to_array(),
			),
			false
		);

		/**
		 * Après chaque synchronisation, réussie ou non.
		 *
		 * @param SyncReport $report  Rapport.
		 * @param string     $trigger Origine : `manual` ou `webhook`.
		 */
		do_action( 'mdgitpub_after_sync', $report, $trigger );

		return array(
			'status' => self::STATUS_DONE,
			'report' => $report,
		);
	}

	/**
	 * Dernier rapport enregistré.
	 *
	 * @return array{time: int, trigger: string, report: SyncReport}|null
	 */
	public function last_report(): ?array {
		$stored = get_option( self::REPORT_OPTION );
		if ( ! is_array( $stored ) || ! isset( $stored['time'] ) ) {
			return null;
		}

		return array(
			'time'    => (int) $stored['time'],
			'trigger' => is_string( $stored['trigger'] ?? null ) ? $stored['trigger'] : 'manual',
			'report'  => SyncReport::from_array( $stored['report'] ?? null ),
		);
	}

	/**
	 * Assemble le synchroniseur à partir des réglages.
	 *
	 * @return Synchronizer
	 */
	private function synchronizer(): Synchronizer {
		$settings         = $this->settings->get();
		[ $owner, $repo ] = $this->settings->repository_parts();
		$source           = new GitHubSource( new WordPressHttpClient(), $owner, $repo, $settings['branch'], $this->vault->get() );

		/**
		 * Remplace la source du dépôt, par exemple par une GitHub App.
		 *
		 * @param RepositorySource     $source   Source GitHub par jeton.
		 * @param array<string, mixed> $settings Réglages du plugin.
		 */
		$filtered = apply_filters( 'mdgitpub_source', $source, $settings );
		if ( $filtered instanceof RepositorySource ) {
			$source = $filtered;
		}

		return new Synchronizer(
			$source,
			new PostStore( $settings['default_author'] ),
			new ArticleParser( new MarkdownConverter() ),
			new SyncPlanner(),
			$settings['folder']
		);
	}
}
