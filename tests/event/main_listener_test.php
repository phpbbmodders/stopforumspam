<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\event;

/**
 * Stands in for phpBB's function of this name, which needs a database
 *
 * @param string $email
 * @return string|false
 */
function validate_user_email($email)
{
	return ($email === '') ? 'EMAIL_INVALID' : false;
}

namespace phpbbmodders\stopforumspam\tests\event;

use phpbbmodders\stopforumspam\core\sfsapi;
use phpbbmodders\stopforumspam\core\sfsgroups;
use phpbbmodders\stopforumspam\core\sfsqueue;
use phpbbmodders\stopforumspam\event\main_listener;

/**
 * Tests \phpbbmodders\stopforumspam\event\main_listener
 */
class main_listener_test extends \phpbb_test_case
{
	const LISTED = '{"success":1,"username":{"frequency":0,"appears":0},"email":{"frequency":9,"appears":1},"ip":{"frequency":0,"appears":0}}';

	/** @var \phpbb\config\config */
	protected $config;

	/** @var array Submitted form fields, by name */
	protected $form = [];

	/** @var \PHPUnit\Framework\MockObject\MockObject */
	protected $sfsapi;

	/** @var \phpbb\user */
	protected $user;

	protected function setUp(): void
	{
		parent::setUp();

		global $phpbb_root_path, $phpEx;
		if (!defined('ANONYMOUS'))
		{
			require_once $phpbb_root_path . 'includes/constants.' . $phpEx;
		}

		$this->config = new \phpbb\config\config([
			'allow_sfs'						=> 1,
			'sfs_contactadmin'				=> 1,
			'sfs_down'						=> 0,
			'sfs_ban_ip'					=> 1,
			'sfs_threshold'					=> 5,
			'sfs_by_name'					=> 1,
			'sfs_by_email'					=> 1,
			'sfs_by_ip'						=> 1,
			'sfs_log_message'				=> 0,
			'sfs_fake_redirect_spammers'	=> 1,
			'contact_admin_form_enable'		=> 0,
		]);
		$this->form = [];
		$this->sfsapi = $this->mock(sfsapi::class);
		$this->user = $this->mock('\phpbb\user');
		$this->user->data = ['user_id' => ANONYMOUS];
		$this->user->ip = '192.0.2.1';
	}

	/**
	 * @param string $class
	 * @return \PHPUnit\Framework\MockObject\MockObject
	 */
	protected function mock($class)
	{
		return $this->getMockBuilder($class)->disableOriginalConstructor()->getMock();
	}

	/**
	 * @return main_listener|\PHPUnit\Framework\MockObject\MockObject With the fake success page replaced, as it ends the request
	 */
	protected function listener()
	{
		global $phpbb_root_path, $phpEx;

		$language = $this->mock('\phpbb\language\language');
		$language->method('lang')->willReturnArgument(0);
		$request = $this->mock('\phpbb\request\request');
		$request->method('variable')->willReturnCallback(function ($name, $default) {
			return $this->form[$name] ?? $default;
		});

		return $this->getMockBuilder(main_listener::class)
			->setConstructorArgs([
				$this->mock('\phpbb\auth\auth'),
				$this->mock('\phpbb\cache\service'),
				$this->config,
				$this->mock('\phpbb\controller\helper'),
				$language,
				$this->mock('\phpbb\log\log'),
				$request,
				$this->mock('\phpbb\template\template'),
				$this->user,
				$this->mock(sfsgroups::class),
				$this->sfsapi,
				$this->mock(sfsqueue::class),
				$phpbb_root_path,
				$phpEx,
			])
			->onlyMethods(['trigger_fake_redirect'])
			->getMock();
	}

	/**
	 * @return \phpbb\event\data A registration or Contact Admin submission without errors
	 */
	protected static function submission()
	{
		return new \phpbb\event\data([
			'error'	=> [],
			'data'	=> ['username' => 'Someone', 'email' => 'someone@example.com'],
		]);
	}

	/**
	 * @param bool $submit False for a preview
	 * @return \phpbb\event\data A guest's post without errors
	 */
	protected static function guest_post($submit)
	{
		return new \phpbb\event\data([
			'error'		=> [],
			'submit'	=> $submit,
			'post_data'	=> ['username' => 'Someone', 'email' => 'someone@example.com', 'user_ip' => '192.0.2.1'],
		]);
	}

	public function test_guest_name_is_kept_as_typed()
	{
		$this->form = ['username' => 'ÉMILE', 'email' => 'Emile@Example.com'];
		$event = new \phpbb\event\data(['mode' => 'reply', 'post_data' => ['username' => 'Émile Zola']]);

		$this->listener()->poster_modify_message_text($event);

		$this->assertSame('Émile Zola', $event['post_data']['username']);
		$this->assertSame('emile@example.com', $event['post_data']['email']);
	}

	public function test_listed_spammer_registering_gets_the_fake_success_page()
	{
		$this->sfsapi->method('sfsapi')->willReturn(self::LISTED);
		$listener = $this->listener();
		$listener->expects($this->once())->method('trigger_fake_redirect');

		$listener->user_sfs_validate_registration(self::submission());
	}

	public function test_registering_while_the_service_is_down_shows_the_error()
	{
		$this->sfsapi->method('sfsapi')->willReturn(false);
		$listener = $this->listener();
		$listener->expects($this->never())->method('trigger_fake_redirect');
		$event = self::submission();

		$listener->user_sfs_validate_registration($event);

		$this->assertSame(['SFS_ERROR_MESSAGE'], $event['error']);
	}

	public function test_contact_admin_never_shows_the_registration_success_page()
	{
		$this->sfsapi->method('sfsapi')->willReturn(self::LISTED);
		$listener = $this->listener();
		$listener->expects($this->never())->method('trigger_fake_redirect');
		$event = self::submission();

		$listener->user_sfs_validate_contactadmin($event);

		$this->assertCount(1, $event['error']);
	}

	public function test_preview_is_not_looked_up()
	{
		$this->sfsapi->expects($this->never())->method('sfsapi');
		$this->sfsapi->expects($this->never())->method('sfs_ban');
		$event = self::guest_post(false);

		$this->listener()->user_sfs_validate_posting($event);

		$this->assertSame([], $event['error']);
	}

	public function test_listed_guest_is_refused_and_banned_when_posting()
	{
		$this->sfsapi->method('sfsapi')->willReturn(self::LISTED);
		$this->sfsapi->expects($this->once())->method('sfs_ban')->with('ip', '192.0.2.1', 9);
		$event = self::guest_post(true);

		$this->listener()->user_sfs_validate_posting($event);

		$this->assertCount(1, $event['error']);
	}

	public static function answer_data()
	{
		return [
			'fields without a frequency'	=> ['{"success":1,"username":{"error":"invalid"},"ip":{"frequency":0,"appears":0}}', []],
			'a failed lookup'				=> ['{"success":0,"error":"invalid ip"}', ['SFS_ERROR_MESSAGE']],
		];
	}

	/**
	 * @dataProvider answer_data
	 */
	public function test_incomplete_answers($json, $expected)
	{
		$this->sfsapi->method('sfsapi')->willReturn($json);
		$event = self::submission();

		$this->listener()->user_sfs_validate_registration($event);

		$this->assertSame($expected, $event['error']);
	}
}
