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
 * @since 2.0.1
 * @file
 * @ingroup Lingo
 */

namespace Lingo\Tests\Integration;

use Lingo\Backend;
use Lingo\LingoParser;
use Lingo\Tests\Util\XmlFileProvider;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\ParserOutputFlags;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use ParserOptions;
use ReflectionClass;

/**
 * @group extensions-lingo
 * @group Database
 *
 * @coversNothing
 *
 * @ingroup Lingo
 * @ingroup Test
 * @since 2.0.1
 * @author Stephan Gambke
 */
class ArticleAnnotationTest extends MediaWikiIntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->overrideConfigValue( 'exLingoDisplayOnce', false );
	}

	protected function tearDown(): void {
		// reset LingoParser singleton
		$lingoParser = LingoParser::getInstance();
		$reflection = new ReflectionClass( $lingoParser );
		$instance = $reflection->getProperty( 'parserSingleton' );
		$instance->setValue( null, null );
		parent::tearDown();
	}

	/**
	 * Terms are marked on the ParserOutput from the hook, even when that output
	 * did not come from the shared parser.
	 *
	 * @covers \Lingo\LingoParser::parse
	 */
	public function testAnnotatesParserOutputWithoutSharedParser() {
		$output = new ParserOutput();
		$output->setContentHolderText( '<p>Foo</p>' );
		$title = Title::newFromText( 'Example' );

		$backend = $this->getMockForAbstractClass( Backend::class );
		$backend->method( 'next' )->willReturnOnConsecutiveCalls(
			[ 'Foo', 'A foo', null, null, null ],
			null
		);

		$lingoParser = new LingoParser();
		$lingoParser->setBackend( $backend );
		$lingoParser->parse( $output, $title );

		$this->assertStringContainsString( 'mw-lingo-term', $output->getContentHolderText() );
	}

	/**
	 * A definition parsed on a fresh parser still lands its modules, styles,
	 * cache expiry, and used options on the page output. The fragment follows
	 * the legacy parser even when the wiki default is Parsoid.
	 *
	 * @covers \Lingo\LingoParser::parse
	 */
	public function testDefinitionFragmentCopiesMetadataAndStaysLegacy() {
		$this->overrideConfigValue( 'UseParsoidParser', true );
		$this->assertTrue(
			$this->getServiceContainer()->getMainConfig()->get( 'UseParsoidParser' )
		);
		$this->setTemporaryHook( 'ParserFirstCallInit', static function ( Parser $parser ) {
			$parser->setHook(
				'lingometatest',
				static function ( $content, array $attributes, Parser $parser, $frame ) {
					$parser->getOutput()->addModules( [ 'ext.lingo.test' ] );
					$parser->getOutput()->addModuleStyles( [ 'ext.lingo.test.styles' ] );
					$parser->getOutput()->updateCacheExpiry( 15 );
					return $parser->getOptions()->getUseParsoid() ? 'parsoid-on' : 'parsoid-off';
				}
			);
		} );

		$output = new ParserOutput();
		$output->setContentHolderText( '<p>Foo</p>' );
		$title = Title::newFromText( 'Example' );

		$backend = $this->getMockForAbstractClass( Backend::class );
		$backend->method( 'next' )->willReturnOnConsecutiveCalls(
			[ 'Foo', '<lingometatest/>', null, null, null ],
			null
		);

		$lingoParser = new LingoParser();
		$lingoParser->setBackend( $backend );
		$lingoParser->parse( $output, $title );

		$text = $output->getContentHolderText();
		$this->assertStringContainsString( 'parsoid-off', $text );
		$this->assertStringNotContainsString( 'parsoid-on', $text );
		$this->assertContains( 'ext.lingo.test', $output->getModules() );
		$this->assertContains( 'ext.lingo.test.styles', $output->getModuleStyles() );
		$this->assertContains( 'useParsoid', $output->getUsedOptions() );
		$this->assertSame( 15, $output->getCacheExpiry() );
		$this->assertFalse( $output->getOutputFlag( ParserOutputFlags::USE_PARSOID ) );
	}

	/**
	 * @dataProvider provideData
	 */
	public function testArticleAnnotation( string $file, string $text, array $glossaryEntries, string $expected ) {
		$title = Title::newFromText( 'Foo' );
		$parser = $this->getServiceContainer()->getParser();
		$parser->parse( $text, $title, ParserOptions::newFromAnon() );

		$backend = $this->getMockForAbstractClass( Backend::class );
		$backend->method( 'next' )
			->willReturnOnConsecutiveCalls( ...$glossaryEntries );

		$lingoParser = LingoParser::getInstance();
		$lingoParser->setBackend( $backend );

		$lingoParser->parse( $parser->getOutput(), $title );

		$html = $parser->getOutput()->getContentHolderText();
		// Normalize the outer <div class="mw-parser-output"> as we don't really care about it
		$html = preg_replace( '/(<div class=")[^"]*(mw-parser-output)[^>]*>/', '$1$2">', $html );
		$this->assertEquals( $expected, $html );
	}

	public static function provideData() {
		$xmlFileProvider = new XmlFileProvider( __DIR__ . '/../Fixture/articleAnnotation' );
		$files = $xmlFileProvider->getFiles();

		foreach ( $files as $file ) {
			$xml = simplexml_load_file( $file, "SimpleXMLElement", LIBXML_NOCDATA );
			$json = json_encode( $xml );
			$decoded = json_decode( $json, true );

			if ( array_key_exists( 'term', $decoded[ 'glossary-entry' ] ) ) {
				$decoded[ 'glossary-entry' ] = [ $decoded[ 'glossary-entry' ] ];
			}

			$glossaryEntries = [];
			foreach ( $decoded[ 'glossary-entry' ] as $entry ) {
				$glossaryEntries[] = [
					$entry[ 'term' ],
					$entry[ 'definition' ],
					$entry[ 'link' ] ?? null,
					$entry[ 'style' ] ?? null
				];
			}

			yield [
				substr( $file, strlen( __DIR__ . '/../Fixture/articleAnnotation' ) ),
				trim( $decoded[ 'text' ] ),
				$glossaryEntries,
				trim( $decoded[ 'expected' ] ),
			];
		}
	}
}
