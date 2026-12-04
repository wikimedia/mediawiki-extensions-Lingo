<?php
/**
 * This file is part of the MediaWiki extension Lingo.
 *
 * @copyright 2011 - 2018, Stephan Gambke
 * @license GPL-2.0-or-later
 *
 * The Lingo extension is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by the Free
 * Software Foundation; either version 2 of the License, or (at your option) any
 * later version.
 *
 * The Lingo extension is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more
 * details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program. If not, see <http://www.gnu.org/licenses/>.
 *
 * @author Stephan Gambke
 * @since 2.0
 * @file
 * @ingroup Lingo
 */

namespace Lingo\Tests\Integration;

use Lingo\Backend;
use Lingo\BasicBackend;
use Lingo\LingoParser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;

/**
 * @group extensions-lingo
 *
 * @coversDefaultClass \Lingo\LingoParser
 * @covers ::<private>
 * @covers ::<protected>
 *
 * @ingroup Lingo
 * @ingroup Test
 */
class LingoParserTest extends MediaWikiIntegrationTestCase {

	private const DEFAULT_TEST_CONFIG = [
		'contentHolderExpects' => 'atLeastOnce',

		'mwParserProperties' => [],

		'namespace' => 0,
		'text' => 'foo',

		'wgexLingoUseNamespaces' => [],
	];

	/**
	 * This will NOT test the execution path in LingoParser::getInstance where the singleton is actually created as that
	 * path is executed during the initialisation of MW. It will test however that the singleton is of the correct class
	 * and that once created subsequent calls to LingoParser::getInstance will return the same object.
	 *
	 * @covers ::getInstance
	 */
	public function testGetInstance() {
		$singleton = LingoParser::getInstance();

		$this->assertInstanceOf(
			LingoParser::class,
			$singleton
		);

		$this->assertEquals( $singleton, LingoParser::getInstance() );
	}

	/**
	 * @covers ::__construct
	 * @covers ::parse
	 * @dataProvider parseProvider
	 */
	public function testParse( array $config ) {
		// Setup
		$config += self::DEFAULT_TEST_CONFIG;

		[ $output, $title ] = $this->getOutputAndTitle( $config );
		$backend = $this->getBackendMock();

		$parser = new LingoParser();
		$parser->setBackend( $backend );

		$this->overrideConfigValues( [
			'LingoPageName' => 'SomePage',
			'exLingoUseNamespaces' => $config[ 'wgexLingoUseNamespaces' ],
		] );

		// Run
		$parser->parse( $output, $title );
	}

	/**
	 * @return array
	 */
	public static function parseProvider() {
		return [

			// Lingo parser does not start parsing when __NOGLOSSARY__ is set
			[ [
				'contentHolderExpects' => 0,
				'mwParserProperties' => [ 'mDoubleUnderscores' => [ 'noglossary' => true ] ],
			] ],

			// Lingo parser does not start parsing when the page is in an explicitly forbidden namespace
			[ [
				'contentHolderExpects' => 0,
				'namespace' => 100,
				'wgexLingoUseNamespaces' => [ 100 => false ],
			] ],

			// Lingo parser starts parsing when the page is in an explicitly allowed namespace
			[ [
				'namespace' => 100,
				'wgexLingoUseNamespaces' => [ 100 => true ],
			] ],

			// Lingo parser starts parsing when the page is not in an explicitly forbidden namespace
			[ [
				'namespace' => 100,
				'wgexLingoUseNamespaces' => [ 101 => false ],
			] ],

			// Not a real test. Just make sure that it does not break right away.
			[ [
				'contentHolderExpects' => 1,
				'text' => 'foo',
			] ],

		];
	}

	/**
	 * @param array $config
	 * @return array{0:ParserOutput,1:Title}
	 */
	private function getOutputAndTitle( array $config ) {
		$mwTitle = $this->getTitleMock( $config );

		$mwParserOutput = $this->createMock( ParserOutput::class );

		$mwParserOutput->method( 'hasText' )
			->willReturn( true );

		$contentHolderExpects = $config[ 'contentHolderExpects' ];
		if ( $contentHolderExpects === 'atLeastOnce' ) {
			$expectation = $this->atLeastOnce();
		} else {
			$expectation = $this->exactly( $contentHolderExpects );
		}
		$mwParserOutput->expects( $expectation )
			->method( 'getContentHolderText' )
			->willReturn( $config[ 'text' ] );

		$properties = [];
		foreach ( $config[ 'mwParserProperties' ] as $propValue ) {
			if ( $propValue['noglossary'] ) {
				$properties = [ 'noglossary' => '' ];
			}
		}
		$mwParserOutput->method( 'getPageProperties' )
			->willReturn( $properties );

		return [ $mwParserOutput, $mwTitle ];
	}

	/**
	 * @param array $config
	 *
	 * @return Title
	 */
	private function getTitleMock( $config ) {
		if ( array_key_exists( 'mwTitle', $config ) ) {
			return $config[ 'mwTitle' ];
		}

		$mwTitle = $this->createMock( Title::class );

		$mwTitle->method( 'getNamespace' )
			->willReturn( $config[ 'namespace' ] );

		return $mwTitle;
	}

	/**
	 * @return Backend
	 */
	private function getBackendMock() {
		$backend = $this->getMockBuilder( BasicBackend::class )
			->disableOriginalConstructor()
			->onlyMethods( [
				'getLatestRevisionFromTitle',
				'getApprovedRevisionFromTitle',
				'getTitleFromText',
			] )
			->getMock();

		$lingoPageTitle = $this->createMock( Title::class );
		$lingoPageTitle->method( 'getInterwiki' )
			->willReturn( '' );

		$backend->method( 'getTitleFromText' )
			->willReturn( $lingoPageTitle );

		return $backend;
	}

}
