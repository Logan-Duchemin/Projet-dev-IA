<?php
/**
 * Tests de SyncReport.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Core;

use MarkdownGitPublisher\Core\Problem;
use MarkdownGitPublisher\Core\SyncReport;
use PHPUnit\Framework\TestCase;

/**
 * Enregistrement et relecture du rapport.
 */
final class SyncReportTest extends TestCase {

	/**
	 * Un rapport enregistré puis relu est identique.
	 */
	public function test_round_trip(): void {
		$report = new SyncReport();
		$report->add_created( 'a.md' );
		$report->add_updated( 'b.md' );
		$report->add_trashed( 'c.md' );
		$report->set_unchanged( 4 );
		$report->add_error( 'd.md', new Problem( 'status_unknown', 'd.md: bad status.', array( 'value' => 'x' ) ) );
		$report->add_warning( new Problem( 'author_unknown', 'a.md: unknown author.', array( 'author' => 'jdupont' ) ) );
		$report->fail( new Problem( 'token_rejected', 'Token rejected.' ) );

		$copy = SyncReport::from_array( $report->to_array() );

		$this->assertEquals( $report, $copy );
	}

	/**
	 * Des données abîmées donnent un rapport utilisable, sans erreur PHP.
	 */
	public function test_damaged_data_gives_a_usable_report(): void {
		$report = SyncReport::from_array( 'texte' );
		$this->assertSame( array(), $report->created() );
		$this->assertTrue( $report->is_complete() );

		$report = SyncReport::from_array(
			array(
				'created'     => array( 'a.md', 42, array() ),
				'errors'      => array( 'b.md' => 'pas un tableau' ),
				'fatal_error' => array( 'code' => 7 ),
			)
		);
		$this->assertSame( array( 'a.md' ), $report->created() );
		$this->assertSame( 'unknown', $report->errors()['b.md']->code );
		$this->assertSame( 'unknown', $report->fatal_error()?->code );
	}
}
