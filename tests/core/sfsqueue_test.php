<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\tests\core;

use phpbbmodders\stopforumspam\core\sfsapi;
use phpbbmodders\stopforumspam\core\sfsqueue;

/**
 * Tests \phpbbmodders\stopforumspam\core\sfsqueue
 */
class sfsqueue_test extends \phpbb_test_case
{
	const ALL = 7;

	/** @var \phpbb\config\config */
	protected $config;

	/** @var array Values put in the cache, by name */
	protected $cached = [];

	/** @var \PHPUnit\Framework\MockObject\MockObject */
	protected $sfsapi;

	/** @var \PHPUnit\Framework\MockObject\MockObject */
	protected $auth;

	/** @var \phpbb\user */
	protected $user;

	/** @var array Log entries added: operation and data */
	protected $logged = [];

	protected function setUp(): void
	{
		parent::setUp();

		global $phpbb_root_path, $phpEx;
		if (!defined('ANONYMOUS'))
		{
			require_once $phpbb_root_path . 'includes/constants.' . $phpEx;
		}
		if (!function_exists('utf8_strtolower'))
		{
			require_once $phpbb_root_path . 'includes/utf/utf_tools.' . $phpEx;
		}

		$this->config = new \phpbb\config\config([
			'allow_sfs'				=> 1,
			'sfs_queue'				=> 1,
			'sfs_queue_confidence'	=> 50,
			'sfs_queue_down'		=> 0,
			'sfs_threshold'			=> 5,
			'sfs_by_name'			=> 1,
			'sfs_by_email'			=> 1,
			'sfs_by_ip'				=> 1,
			'sfs_log_message'		=> 0,
		]);
		$this->cached = [];
		$this->logged = [];
		$this->sfsapi = $this->getMockBuilder(sfsapi::class)->disableOriginalConstructor()->getMock();
		$this->auth = $this->getMockBuilder('\phpbb\auth\auth')->disableOriginalConstructor()->getMock();
		$this->user = $this->getMockBuilder('\phpbb\user')->disableOriginalConstructor()->getMock();
		$this->user->data = ['user_id' => 5, 'user_new' => 1];
		$this->user->ip = '192.0.2.1';
	}

	/**
	 * @return sfsqueue
	 */
	protected function queue()
	{
		$cache = $this->getMockBuilder('\phpbb\cache\driver\driver_interface')->getMock();
		$cache->method('get')->willReturnCallback(function ($name) {
			return $this->cached[$name] ?? false;
		});
		$cache->method('put')->willReturnCallback(function ($name, $value) {
			$this->cached[$name] = $value;
		});
		$db = $this->getMockBuilder('\phpbb\db\driver\driver_interface')->getMock();
		$log = $this->getMockBuilder('\phpbb\log\log_interface')->getMock();
		$log->method('add')->willReturnCallback(function ($mode, $user_id, $log_ip, $operation, $time = false, $data = []) {
			$this->logged[] = [$operation, $data];
		});

		return new sfsqueue($this->auth, $cache, $this->config, $db, $log, $this->user, $this->sfsapi, 'phpbb_sfs_queue');
	}

	/**
	 * A Stop Forum Spam answer where only the IP is listed
	 *
	 * @param float $confidence
	 * @param int   $frequency
	 * @return array
	 */
	protected static function ip_answer($confidence, $frequency = 3)
	{
		return [
			'success'	=> 1,
			'username'	=> ['frequency' => 0, 'appears' => 0],
			'email'		=> ['frequency' => 0, 'appears' => 0],
			'ip'		=> ['frequency' => $frequency, 'appears' => 1, 'confidence' => $confidence],
		];
	}

	public static function assess_data()
	{
		return [
			'confidence at the setting holds'		=> [self::ip_answer(50.0), self::ALL, false, true],
			'confidence below the setting passes'	=> [self::ip_answer(49.99), self::ALL, false, false],
			'an unchecked field is ignored'			=> [self::ip_answer(99.0), self::ALL & ~sfsqueue::CHECKED_IP, false, false],
			'a member at the block level is held'	=> [self::ip_answer(10.0, 5), self::ALL, true, true],
			'a guest at the block level is not held here'	=> [self::ip_answer(10.0, 5), self::ALL, false, false],
			'no confidence when the field does not appear'	=> [['success' => 1, 'ip' => ['frequency' => 0, 'appears' => 0, 'confidence' => 90]], self::ALL, false, false],
		];
	}

	/**
	 * @dataProvider assess_data
	 */
	public function test_assess($answer, $checked, $member, $expected)
	{
		$result = sfsqueue::assess($answer, $checked, 50, 5, $member);

		$this->assertSame($expected, $result['hold']);
	}

	public function test_assess_keeps_the_scores()
	{
		$answer = self::ip_answer(97.5, 4);
		$answer['email'] = ['frequency' => 255, 'appears' => 1, 'confidence' => 150];

		$result = sfsqueue::assess($answer, self::ALL, 50, 5, false);

		$this->assertSame(['frequency' => 4, 'confidence' => 97.5], $result['ip']);
		$this->assertSame(100.0, $result['email']['confidence'], 'Confidence is capped at 100');
		$this->assertSame(100.0, $result['highest']);
		$this->assertSame(259, $result['sum']);
		$this->assertSame(['frequency' => 0, 'confidence' => 0.0], $result['username']);
	}

	public static function decode_data()
	{
		return [
			'an answer'			=> ['{"success":1,"ip":{"frequency":0,"appears":0}}', true],
			'a failed lookup'	=> ['{"success":0,"error":"invalid ip"}', false],
			'a cURL error'		=> ['{"' . sfsapi::CURL_ERROR_KEY . '":"timed out"}', false],
			'no answer'			=> [false, false],
			'not JSON'			=> ['<html>', false],
		];
	}

	/**
	 * @dataProvider decode_data
	 */
	public function test_decode($json, $is_answer)
	{
		$this->assertSame($is_answer, is_array(sfsqueue::decode($json)));
	}

	public function test_format_confidence()
	{
		$this->assertSame('97.5', sfsqueue::format_confidence(97.5));
		$this->assertSame('50', sfsqueue::format_confidence(50.0));
		$this->assertSame('99.95', sfsqueue::format_confidence(99.95));
	}

	public function test_member_is_held_and_the_answer_cached_under_a_hash()
	{
		$this->sfsapi->expects($this->once())->method('sfsapi')
			->with('query', 'NewMember', '192.0.2.1', 'new@example.com')
			->willReturn(json_encode(self::ip_answer(80.0)));
		$queue = $this->queue();

		$result = $queue->check('NewMember', '192.0.2.1', 'new@example.com');
		$this->assertSame(sfsqueue::REASON_SCORE, $result['reason']);

		// The second post within 10 minutes uses the cached answer
		$this->assertSame(sfsqueue::REASON_SCORE, $queue->check('NewMember', '192.0.2.1', 'new@example.com')['reason']);

		$this->assertCount(1, $this->cached);
		$name = key($this->cached);
		$this->assertStringStartsWith('_sfs_queue_', $name);
		$this->assertStringNotContainsStringIgnoringCase('newmember', $name);
		$this->assertStringNotContainsString('example', $name);
	}

	public function test_member_below_the_setting_is_let_through()
	{
		$this->sfsapi->method('sfsapi')->willReturn(json_encode(self::ip_answer(20.0, 1)));

		$this->assertNull($this->queue()->check('NewMember', '192.0.2.1', 'new@example.com'));
	}

	public function test_service_down_follows_the_setting()
	{
		$this->sfsapi->method('sfsapi')->willReturn(false);

		$this->assertNull($this->queue()->check('NewMember', '192.0.2.1', 'new@example.com'), 'Let through by default');
		$this->assertSame([], $this->cached, 'A failed lookup is not cached');

		$this->config->set('sfs_queue_down', 1);
		$result = $this->queue()->check('NewMember', '192.0.2.1', 'new@example.com');
		$this->assertSame(sfsqueue::REASON_DOWN, $result['reason']);
		$this->assertSame(0, $result['checked']);
	}

	public function test_guest_uses_the_blocking_check_answer()
	{
		$this->user->data = ['user_id' => ANONYMOUS, 'user_new' => 0];
		$this->sfsapi->expects($this->never())->method('sfsapi');
		$queue = $this->queue();

		$this->assertNull($queue->check('guest', '192.0.2.1', 'guest@example.com'), 'No blocking check, nothing to go on');

		$queue->remember_guest_answer(self::ip_answer(75.0));
		$this->assertSame(sfsqueue::REASON_SCORE, $queue->check('guest', '192.0.2.1', 'guest@example.com')['reason']);
	}

	public function test_applies_to_guests_and_new_members_only()
	{
		$this->auth->method('acl_get')->willReturn(false);
		$this->auth->method('acl_getf_global')->willReturn(false);

		$this->assertTrue($this->queue()->applies(), 'Newly registered member');

		$this->user->data = ['user_id' => ANONYMOUS, 'user_new' => 0];
		$this->assertTrue($this->queue()->applies(), 'Guest');

		$this->user->data = ['user_id' => 5, 'user_new' => 0];
		$this->assertFalse($this->queue()->applies(), 'Established member');

		$this->user->data = ['user_id' => 5, 'user_new' => 1];
		$this->config->set('sfs_queue', 0);
		$this->assertFalse($this->queue()->applies(), 'Queue off');
	}

	public function test_never_applies_to_moderators()
	{
		$this->auth->method('acl_get')->willReturn(false);
		$this->auth->method('acl_getf_global')->willReturn(true);

		$this->assertFalse($this->queue()->applies());
	}

	public static function log_data()
	{
		return [
			'score'	=> [sfsqueue::REASON_SCORE, 'LOG_SFS_QUEUED'],
			'down'	=> [sfsqueue::REASON_DOWN, 'LOG_SFS_QUEUED_DOWN'],
		];
	}

	/**
	 * Moderators see the entry in the poster's user notes, so it must have a
	 * text there and never show the email address, not even in entries logged
	 * before it was left out
	 *
	 * @dataProvider log_data
	 */
	public function test_log_entry_has_a_moderator_text_without_the_email($reason, $operation)
	{
		$this->config->set('sfs_log_message', 1);
		$result = sfsqueue::assess(self::ip_answer(80.0), self::ALL, 50, 5, true);

		$this->queue()->hold(7, array_merge($result, ['reason' => $reason]), 'NewMember');

		$this->assertSame($operation, $this->logged[0][0]);
		unset($this->logged[0][1]['reportee_id']);

		$old_entry = ['NewMember', '192.0.2.1', 'new@example.com', '80'];
		foreach (['info_mcp_stopforumspam', 'acp/info_acp_stopforumspam'] as $file)
		{
			$lang = [];
			include __DIR__ . '/../../language/en/' . $file . '.php';

			foreach ([$this->logged[0][1], $old_entry] as $data)
			{
				$text = vsprintf($lang[$operation], $data);
				$this->assertStringNotContainsString('@', $text);
				$this->assertStringContainsString('NewMember', $text);
				$this->assertStringContainsString('192.0.2.1', $text);
				$this->assertSame($reason === sfsqueue::REASON_SCORE, strpos($text, '80%') !== false);
			}
		}
	}
}
