<?php
/**
 * DOCX Extraction Tests
 *
 * The basic DOCX extractor reads word/document.xml. It must never substitute
 * entities or fetch anything while parsing, and it refuses a document that
 * declares a DTD (Word never writes one there).
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.2
 */

use PHPUnit\Framework\TestCase;

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Double: WP_Error (code and data), as in test-email-optin.php.
	 */
	class WP_Error {
		/**
		 * Error code.
		 *
		 * @var string
		 */
		private $code;

		/**
		 * Error data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code = $code;
			$this->data = $data;
		}

		/**
		 * The error code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * The error data.
		 *
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Stub: Whether a value is a WP_Error.
	 *
	 * @param mixed $thing Value.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

/**
 * Tests for the basic DOCX text extractor.
 */
class Test_PressPrimer_Quiz_DOCX_Extraction extends TestCase {

	/**
	 * Temporary files to delete.
	 *
	 * @var string[]
	 */
	private $files = array();

	/**
	 * Skip when ZipArchive is missing.
	 */
	protected function setUp(): void {
		if ( ! class_exists( 'ZipArchive' ) ) {
			$this->markTestSkipped( 'ZipArchive is not available.' );
		}
	}

	/**
	 * Delete the temporary files.
	 */
	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
	}

	/**
	 * Write a DOCX whose word/document.xml is the given XML.
	 *
	 * @param string $document_xml Contents of word/document.xml.
	 * @return string Path to the file.
	 */
	private function make_docx( $document_xml ) {
		$path          = tempnam( sys_get_temp_dir(), 'ppq-docx-' );
		$this->files[] = $path;

		$zip = new ZipArchive();
		$zip->open( $path, ZipArchive::OVERWRITE );
		$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>' );
		$zip->addFromString( 'word/document.xml', $document_xml );
		$zip->close();

		return $path;
	}

	/**
	 * A document.xml with the given paragraphs, each an array of runs.
	 *
	 * @param array  $paragraphs Paragraphs of run texts (already XML-escaped).
	 * @param string $prolog     What goes between the XML declaration and the root.
	 * @return string
	 */
	private function document_xml( array $paragraphs, $prolog = '' ) {
		$body = '';
		foreach ( $paragraphs as $runs ) {
			$body .= '<w:p>';
			foreach ( $runs as $run ) {
				$body .= '<w:r><w:t xml:space="preserve">' . $run . '</w:t></w:r>';
			}
			$body .= '</w:p>';
		}

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . $prolog
			. '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
			. $body . '</w:body></w:document>';
	}

	/**
	 * Extract a file's text.
	 *
	 * @param string $path Path to the DOCX.
	 * @return string|WP_Error
	 */
	private function extract( $path ) {
		$processor = ( new ReflectionClass( PressPrimer_Quiz_File_Processor::class ) )->newInstanceWithoutConstructor();
		return $processor->extract_docx_text( $path );
	}

	/**
	 * Paragraphs come out one per line, with runs joined and XML escapes decoded.
	 */
	public function test_ordinary_document_is_extracted() {
		$xml = $this->document_xml(
			array(
				array( 'Photosynthesis ', 'happens in the chloroplasts.' ),
				array( 'Salt &amp; water: 2 &lt; 3, caf&#233;.' ),
			)
		);

		$this->assertSame(
			"Photosynthesis happens in the chloroplasts.\nSalt & water: 2 < 3, caf\u{e9}.",
			$this->extract( $this->make_docx( $xml ) )
		);
	}

	/**
	 * A UTF-16 document is read as well.
	 */
	public function test_utf16_document_is_extracted() {
		$xml = str_replace( 'encoding="UTF-8"', 'encoding="UTF-16"', $this->document_xml( array( array( 'Mitochondria make ATP.' ) ) ) );
		$xml = "\xFF\xFE" . mb_convert_encoding( $xml, 'UTF-16LE', 'UTF-8' );

		$this->assertSame( 'Mitochondria make ATP.', $this->extract( $this->make_docx( $xml ) ) );
	}

	/**
	 * A document that declares a DTD is refused with the usual extraction error.
	 */
	public function test_document_with_a_dtd_is_refused() {
		$xml    = $this->document_xml( array( array( 'Plain text.' ) ), '<!DOCTYPE w:document>' );
		$result = $this->extract( $this->make_docx( $xml ) );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'ppq_docx_extraction_failed', $result->get_error_code() );
	}

	/**
	 * The DTD check runs on the parsed document, so the encoding doesn't hide one.
	 */
	public function test_utf16_document_with_a_dtd_is_refused() {
		$xml    = str_replace( 'encoding="UTF-8"', 'encoding="UTF-16"', $this->document_xml( array( array( 'Plain text.' ) ), '<!DOCTYPE w:document>' ) );
		$xml    = "\xFF\xFE" . mb_convert_encoding( $xml, 'UTF-16LE', 'UTF-8' );
		$result = $this->extract( $this->make_docx( $xml ) );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'ppq_docx_extraction_failed', $result->get_error_code() );
	}

	/**
	 * The parser runs without the flags that substitute entities or pull in other files.
	 */
	public function test_parser_flags() {
		$source = file_get_contents( PRESSPRIMER_QUIZ_PLUGIN_PATH . 'includes/services/class-ppq-file-processor.php' );

		$this->assertStringNotContainsString( 'LIBXML_NOENT', $source );
		$this->assertStringNotContainsString( 'LIBXML_XINCLUDE', $source );
		$this->assertStringNotContainsString( 'LIBXML_DTDLOAD', $source );
		$this->assertStringContainsString( 'LIBXML_NONET', $source );
	}
}
