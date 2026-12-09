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

use local_jedomi\ai\fake_curl;
use local_jedomi\datacurso\datacurso_api_base;
use local_jedomi\datacurso\license;
use local_jedomi\local\secret_store;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/jedomi/tests/fixtures/fake_curl.php');

/**
 * Tests for the credit balance of the Datacurso license.
 *
 * @package    local_jedomi
 * @category   test
 * @copyright  2026 Datacurso <developer@datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_jedomi\local\service\credit_balance_service
 * @covers     \local_jedomi\datacurso\datacurso_api
 */
final class credit_balance_service_test extends \advanced_testcase {
    /** @var fake_curl Transport double. */
    private fake_curl $curl;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->curl = new fake_curl();
        datacurso_api_base::set_transport_for_testing(fn(): \curl => $this->curl);
    }

    #[\Override]
    protected function tearDown(): void {
        datacurso_api_base::set_transport_for_testing(null);
        parent::tearDown();
    }

    /**
     * The balance comes from GET tokens/saldo of the shop, with the license in the header.
     */
    public function test_balance_is_read_from_the_shop(): void {
        secret_store::set(license::SETTING, 'lic-1');
        $this->curl->enqueue('{"status":"success","saldo_actual":1250}');

        $result = credit_balance_service::get_balance();

        $this->assertSame(['status' => 'success', 'balance' => 1250, 'message' => ''], $result);
        $call = $this->curl->calls[0];
        $this->assertStringStartsWith('https://shop.datacurso.com/', $call['url']);
        $this->assertStringContainsString('saldo', urldecode($call['url']));
        $this->assertContains('License-Key: lic-1', $call['options']['CURLOPT_HTTPHEADER']);
    }

    /**
     * Without a license the shop is not called.
     */
    public function test_no_license_does_not_call_the_shop(): void {
        $result = credit_balance_service::get_balance();

        $this->assertSame(credit_balance_service::STATUS_NO_LICENSE, $result['status']);
        $this->assertSame(get_string('datacurso_balance_nolicense', 'local_jedomi'), $result['message']);
        $this->assertCount(0, $this->curl->calls);
    }

    /**
     * Failures give an error text, never the answer of the shop.
     */
    public function test_failures_give_an_error_text(): void {
        secret_store::set(license::SETTING, 'lic-1');
        $this->curl->enqueue('{"status":"error","detail":"internal secret"}');
        $this->curl->enqueue('internal secret', 500);
        $this->curl->enqueue('', 0, 'Could not resolve host', 6);

        foreach ([1, 2, 3] as $attempt) {
            $result = credit_balance_service::get_balance();

            $this->assertSame(credit_balance_service::STATUS_ERROR, $result['status'], (string) $attempt);
            $this->assertSame(0, $result['balance']);
            $this->assertSame(get_string('datacurso_balance_error', 'local_jedomi'), $result['message']);
            $this->assertStringNotContainsString('secret', $result['message']);
        }
        $this->assertDebuggingCalledCount(2);
    }

    /**
     * The shop client sends the license over HTTPS only.
     */
    public function test_the_shop_client_uses_https(): void {
        $api = new \local_jedomi\datacurso\datacurso_api('lic-1');
        $this->curl->enqueue('{"status":"success","saldo_actual":1}');

        $this->assertSame(1, (int) $api->get('/tokens/saldo')['saldo_actual']);
        $this->assertStringStartsWith('https://', $this->curl->calls[0]['url']);
    }
}
