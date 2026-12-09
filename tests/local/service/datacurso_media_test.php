<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_jedomi\local\service;

use local_jedomi\ai\ai_service;
use local_jedomi\ai\fake_curl;
use local_jedomi\ai\model_settings;
use local_jedomi\datacurso\datacurso_api_base;
use local_jedomi\datacurso\license;
use local_jedomi\datacurso\license_region;
use local_jedomi\local\secret_store;
use local_jedomi\plugin_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_curl.php');

/**
 * Tests for the media services (audio, speech, images, files) over the Datacurso service routes.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\audio_service
 * @covers     \local_jedomi\local\service\speech_service
 * @covers     \local_jedomi\local\service\vision_service
 * @covers     \local_jedomi\local\service\file_extraction_service
 * @covers     \local_jedomi\local\service\upload_service
 */
final class datacurso_media_test extends \advanced_testcase {
    /** @var fake_curl Transport double. */
    private fake_curl $curl;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->curl = new fake_curl();
        datacurso_api_base::set_transport_for_testing(fn(): \curl => $this->curl);
        plugin_state::set_enabled(true);
        set_config('ai_service', ai_service::DATACURSO, 'local_jedomi');
        secret_store::set(license::SETTING, 'lic-media');
        license_region::remember(false, license::fingerprint());
    }

    #[\Override]
    protected function tearDown(): void {
        datacurso_api_base::set_transport_for_testing(null);
        parent::tearDown();
    }

    /**
     * Write a file of a given size to a temporary directory.
     *
     * @param string $name File name.
     * @param int $bytes Size.
     * @return string Path.
     */
    private function make_file(string $name, int $bytes = 4096): string {
        $path = make_request_directory() . '/' . $name;
        file_put_contents($path, str_repeat('a', $bytes));
        return $path;
    }

    /**
     * Audio goes to the transcription route with the audio model of Datacurso and the language of the user.
     */
    public function test_audio_is_transcribed_through_the_datacurso_route(): void {
        $user = $this->getDataGenerator()->create_user(['lang' => 'en']);
        $this->curl->enqueue('{"text":" hola ","duration_seconds":2.5,"model":"jedomi/openai/whisper-large-v3-turbo"}');

        $result = audio_service::transcribe_upload((int) $user->id, $this->make_file('voice.mp3'), 'voice.mp3');

        $this->assertSame('hola', $result['text']);
        $this->assertSame(2.5, $result['duration_seconds']);
        $call = $this->curl->calls[0];
        $this->assertSame('https://plugins-ai.datacurso.com/jedomi/v1/audio/transcriptions', $call['url']);
        $this->assertContains('License-Key: lic-media', $call['options']['CURLOPT_HTTPHEADER']);
        $this->assertSame(model_settings::DATACURSO_AUDIO_MODEL, $call['params']['model']);
        $this->assertInstanceOf(\CURLFile::class, $call['params']['file']);
        $this->assertNotSame((string) $user->id, $call['params']['userid']);
    }

    /**
     * An answer without text is an unreadable recording.
     */
    public function test_audio_without_text_is_unreadable(): void {
        $this->curl->enqueue('{"text":""}');

        $this->expectExceptionMessage(get_string('audio_error_unreadable', 'local_jedomi'));
        audio_service::transcribe_upload(0, $this->make_file('voice.mp3'), 'voice.mp3');
    }

    /**
     * Text is read aloud through the speech route with the model and the voice of Datacurso, and the audio comes back
     * unchanged.
     */
    public function test_speech_goes_through_the_datacurso_route(): void {
        $user = $this->getDataGenerator()->create_user();
        $audio = "ID3\x03\x00\xff\xfb audio";
        $this->curl->enqueue($audio);

        $result = speech_service::synthesise((int) $user->id, 'Hello everybody');

        $this->assertSame($audio, $result);
        $call = $this->curl->calls[0];
        $this->assertSame('https://plugins-ai.datacurso.com/jedomi/v1/audio/speech', $call['url']);
        $body = $this->curl->last_body();
        $this->assertSame(model_settings::DATACURSO_SPEECH_MODEL, $body['model']);
        $this->assertSame(model_settings::DATACURSO_SPEECH_VOICE, $body['voice']);
        $this->assertSame(\local_jedomi\datacurso\outbound_privacy::pseudonymise_userid((int) $user->id), $body['userid']);
    }

    /**
     * An image goes to the vision route with the vision model and the question.
     */
    public function test_an_image_is_read_through_the_datacurso_route(): void {
        $this->curl->enqueue('{"text":"a cat","model":"m","pages_total":null,"pages_vision":[],"pages_skipped":[]}');

        $result = vision_service::read_upload(0, $this->make_file('cat.png'), 'cat.png', 'What is it?');

        $this->assertSame('a cat', $result['text']);
        $call = $this->curl->calls[0];
        $this->assertSame('https://plugins-ai.datacurso.com/jedomi/v1/files/read', $call['url']);
        $this->assertSame(model_settings::DATACURSO_VISION_MODEL, $call['params']['model']);
        $this->assertSame('What is it?', $call['params']['question']);
        $this->assertArrayNotHasKey('pages', $call['params'], 'Empty fields are not sent');
    }

    /**
     * A document goes to the extraction route; a scanned PDF (422) is read again by the vision route.
     */
    public function test_documents_go_to_the_extraction_route_and_scanned_pdfs_to_vision(): void {
        $this->curl->enqueue('{"text":"hello","format":"txt","chars":5}');

        $result = file_extraction_service::extract_upload(0, $this->make_file('notes.txt'), 'notes.txt');

        $this->assertSame('hello', $result['text']);
        $this->assertSame('https://plugins-ai.datacurso.com/jedomi/v1/files/extract', $this->curl->calls[0]['url']);

        $this->curl->enqueue('{"detail":"no text"}', 422);
        $this->curl->enqueue('{"text":"scanned text","model":"m","pages_total":3,"pages_vision":[1,2,3],"pages_skipped":[]}');
        $result = file_extraction_service::extract_upload(0, $this->make_file('scan.pdf'), 'scan.pdf');

        $this->assertSame('scanned text', $result['text']);
        $this->assertSame('pdf', $result['format']);
        $this->assertSame(3, $result['pages']);
        $this->assertSame('https://plugins-ai.datacurso.com/jedomi/v1/files/extract', $this->curl->calls[1]['url']);
        $this->assertSame('https://plugins-ai.datacurso.com/jedomi/v1/files/read', $this->curl->calls[2]['url']);
        $this->assertDebuggingCalled();
    }

    /**
     * Word documents are sent to the service, which reads them (the custom service refuses them).
     */
    public function test_office_documents_are_sent_to_datacurso(): void {
        $this->curl->enqueue('{"text":"doc text","format":"docx"}');

        $result = file_extraction_service::extract_upload(0, $this->make_file('a.docx'), 'a.docx');

        $this->assertSame('doc text', $result['text']);
        $this->assertCount(1, $this->curl->calls);
    }

    /**
     * Each error of the service becomes the message of its route, with the status mapped as it was; a license error is the
     * license message.
     */
    public function test_service_errors_become_user_messages(): void {
        $this->curl->enqueue('{"detail":"big"}', 413);
        try {
            file_extraction_service::extract_upload(0, $this->make_file('a.txt'), 'a.txt');
            $this->fail('A refused file must raise an exception');
        } catch (\moodle_exception $e) {
            $error = file_extraction_service::error_for($e);
            $this->assertSame('file_too_large', $error['code']);
        }

        $this->curl->enqueue('{"detail":"license_not_allowed"}', 403);
        try {
            audio_service::transcribe_upload(0, $this->make_file('voice.mp3'), 'voice.mp3');
            $this->fail('A refused license must raise an exception');
        } catch (\moodle_exception $e) {
            $error = audio_service::error_for($e);
            $this->assertSame('license', $error['code']);
            $this->assertSame(get_string('ai_error_license', 'local_jedomi'), $error['message']);
        }
        $this->assertDebuggingCalledCount(2);
    }

    /**
     * With the custom service nothing goes to Datacurso.
     */
    public function test_the_custom_service_never_reaches_datacurso(): void {
        set_config('ai_service', 'custom', 'local_jedomi');

        try {
            audio_service::transcribe_upload(0, $this->make_file('voice.mp3'), 'voice.mp3');
            $this->fail('The custom audio feature is off without its model');
        } catch (\moodle_exception $e) {
            $this->assertSame('audio_error_disabled', $e->errorcode);
        }
        $this->assertCount(0, $this->curl->calls);
    }
}
