<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\core;

use phpbb\auth\auth;
use phpbb\cache\driver\driver_interface as cache_driver;
use phpbb\config\config;
use phpbb\db\driver\driver_interface as db;
use phpbb\log\log_interface as log;
use phpbb\user;

/**
 * Decides which new posts go to the approval queue, and keeps the list of
 * posts it sent there.
 *
 * A post is held when the highest Stop Forum Spam confidence of the checked
 * fields reaches the board's setting. Newly registered members are also held,
 * never refused, when their summed frequency reaches the blocking threshold;
 * guests at that level are blocked before they get here. Admins and
 * moderators are never checked.
 */
class sfsqueue
{
	/** Seconds a member's Stop Forum Spam answer is kept in the cache */
	const CACHE_TTL = 600;

	/** Bits of the checked column: which fields were looked up */
	const CHECKED_USERNAME = 1;
	const CHECKED_EMAIL = 2;
	const CHECKED_IP = 4;

	/** Why a post was held */
	const REASON_SCORE = 'score';
	const REASON_DOWN = 'down';

	/** @var auth */
	protected $auth;

	/** @var cache_driver */
	protected $cache;

	/** @var config */
	protected $config;

	/** @var db */
	protected $db;

	/** @var log */
	protected $log;

	/** @var user */
	protected $user;

	/** @var sfsapi */
	protected $sfsapi;

	/** @var string Table of held posts */
	protected $queue_table;

	/** @var array|null|false The guest's answer from the blocking check: array, null when down, false when none */
	protected $guest_answer = false;

	public function __construct(auth $auth, cache_driver $cache_driver, config $config, db $db, log $log, user $user, sfsapi $sfsapi, string $sfs_queue_table)
	{
		$this->auth = $auth;
		$this->cache = $cache_driver;
		$this->config = $config;
		$this->db = $db;
		$this->log = $log;
		$this->user = $user;
		$this->sfsapi = $sfsapi;
		$this->queue_table = $sfs_queue_table;
	}

	/**
	 * Does the current user's new post need checking?
	 *
	 * @return bool True for guests and newly registered members, when the queue is on
	 */
	public function applies()
	{
		if (empty($this->config['allow_sfs']) || empty($this->config['sfs_queue']))
		{
			return false;
		}

		if ($this->user->data['user_id'] == ANONYMOUS)
		{
			return true;
		}

		return !empty($this->user->data['user_new']) && !$this->auth->acl_get('a_') && !$this->auth->acl_getf_global('m_');
	}

	/**
	 * Keep the answer the guest blocking check already got, so it isn't asked twice
	 *
	 * @param array|null $answer Decoded answer, or null when Stop Forum Spam couldn't be reached
	 * @return void
	 */
	public function remember_guest_answer($answer)
	{
		$this->guest_answer = $answer;
	}

	/**
	 * Decide whether the current user's new post is held
	 *
	 * @param string $username User name to look up
	 * @param string $ip       IP address to look up
	 * @param string $email    Email address to look up
	 * @return array|null Result of assess() plus 'reason', or null to let the post through
	 */
	public function check($username, $ip, $email)
	{
		if ($this->user->data['user_id'] == ANONYMOUS)
		{
			// The blocking check didn't run, so there is nothing to go on
			if ($this->guest_answer === false)
			{
				return null;
			}
			$answer = $this->guest_answer;
			$member = false;
		}
		else
		{
			$answer = $this->member_answer($username, $ip, $email);
			$member = true;
		}

		if ($answer === null)
		{
			if (empty($this->config['sfs_queue_down']))
			{
				return null;
			}
			return array_merge(self::assess([], 0, 0, 0, false), ['reason' => self::REASON_DOWN]);
		}

		$result = self::assess($answer, $this->checked_fields(), (int) $this->config['sfs_queue_confidence'], (int) $this->config['sfs_threshold'], $member);

		return $result['hold'] ? array_merge($result, ['reason' => self::REASON_SCORE]) : null;
	}

	/**
	 * Work out the scores of one Stop Forum Spam answer
	 *
	 * @param array $answer               Decoded JSON answer
	 * @param int   $checked              CHECKED_* bits of the fields to count
	 * @param int   $confidence_threshold Hold at or above this confidence (1-100)
	 * @param int   $frequency_threshold  Hold members at or above this summed frequency
	 * @param bool  $member               Whether the poster is a member
	 * @return array hold, checked, highest, sum, and frequency/confidence per field
	 */
	public static function assess(array $answer, $checked, $confidence_threshold, $frequency_threshold, $member)
	{
		$fields = ['username' => self::CHECKED_USERNAME, 'email' => self::CHECKED_EMAIL, 'ip' => self::CHECKED_IP];
		$result = ['checked' => (int) $checked, 'highest' => 0.0, 'sum' => 0];

		foreach ($fields as $field => $bit)
		{
			$frequency = 0;
			$confidence = 0.0;

			if (($checked & $bit) && isset($answer[$field]) && is_array($answer[$field]))
			{
				$frequency = (int) ($answer[$field]['frequency'] ?? 0);
				$confidence = !empty($answer[$field]['appears']) ? min(100.0, max(0.0, (float) ($answer[$field]['confidence'] ?? 0))) : 0.0;
			}

			$result[$field] = ['frequency' => $frequency, 'confidence' => $confidence];
			$result['highest'] = max($result['highest'], $confidence);
			$result['sum'] += $frequency;
		}

		$result['hold'] = ($confidence_threshold > 0 && $result['highest'] >= $confidence_threshold)
			|| ($member && $frequency_threshold > 0 && $result['sum'] >= $frequency_threshold);

		return $result;
	}

	/**
	 * Record a held post and log it
	 *
	 * Moderators see the log entry in the poster's user notes, so it leaves out
	 * the email address.
	 *
	 * @param int    $post_id  The held post
	 * @param array  $result   What check() returned
	 * @param string $username The poster's name
	 * @return void
	 */
	public function hold($post_id, array $result, $username)
	{
		$sql = 'INSERT INTO ' . $this->queue_table . ' ' . $this->db->sql_build_array('INSERT', [
			'post_id'			=> (int) $post_id,
			'queue_time'		=> time(),
			'queue_reason'		=> $result['reason'],
			'queue_checked'		=> (int) $result['checked'],
			'username_freq'		=> $result['username']['frequency'],
			'username_conf'		=> $result['username']['confidence'],
			'email_freq'		=> $result['email']['frequency'],
			'email_conf'		=> $result['email']['confidence'],
			'ip_freq'			=> $result['ip']['frequency'],
			'ip_conf'			=> $result['ip']['confidence'],
		]);
		$this->db->sql_query($sql);

		if (!empty($this->config['sfs_log_message']))
		{
			$operation = ($result['reason'] === self::REASON_DOWN) ? 'LOG_SFS_QUEUED_DOWN' : 'LOG_SFS_QUEUED';
			$this->log->add('user', $this->user->data['user_id'], $this->user->ip, $operation, false, [
				'reportee_id'	=> (int) $this->user->data['user_id'],
				$username,
				$this->user->ip,
				'', // Older entries have the email address here, which is no longer shown
				self::format_confidence($result['highest']),
			]);
		}
	}

	/**
	 * Forget held posts that were approved, disapproved or deleted
	 *
	 * @param array $post_ids Post ids
	 * @return void
	 */
	public function forget(array $post_ids)
	{
		$post_ids = array_filter(array_map('intval', $post_ids));

		if ($post_ids)
		{
			$this->db->sql_query('DELETE FROM ' . $this->queue_table . ' WHERE ' . $this->db->sql_in_set('post_id', $post_ids));
		}
	}

	/**
	 * Show a confidence without trailing zeros, e.g. 97.5
	 *
	 * @param float $confidence
	 * @return string
	 */
	public static function format_confidence($confidence)
	{
		return rtrim(rtrim(number_format((float) $confidence, 2, '.', ''), '0'), '.');
	}

	/**
	 * The CHECKED_* bits for the fields the settings check
	 *
	 * @return int
	 */
	protected function checked_fields()
	{
		return (!empty($this->config['sfs_by_name']) ? self::CHECKED_USERNAME : 0)
			| (!empty($this->config['sfs_by_email']) ? self::CHECKED_EMAIL : 0)
			| (!empty($this->config['sfs_by_ip']) ? self::CHECKED_IP : 0);
	}

	/**
	 * Ask Stop Forum Spam about a member, using an answer from the last 10 minutes if there is one
	 *
	 * @param string $username
	 * @param string $ip
	 * @param string $email
	 * @return array|null Decoded answer, or null when Stop Forum Spam couldn't be reached
	 */
	protected function member_answer($username, $ip, $email)
	{
		// The cache name is a hash, so the cache files don't show who was looked up
		$cache_name = '_sfs_queue_' . hash('sha256', utf8_strtolower($username) . "\n" . $ip . "\n" . strtolower($email));

		$answer = $this->cache->get($cache_name);
		if (is_array($answer))
		{
			return $answer;
		}

		$json = $this->sfsapi->sfsapi('query', $username, $ip, $email);
		$answer = self::decode($json);

		if ($answer === null)
		{
			if (!empty($this->config['sfs_log_message']))
			{
				$this->log->add('admin', $this->user->data['user_id'], $ip, 'LOG_SFS_DOWN');
			}
			return null;
		}

		$this->cache->put($cache_name, $answer, self::CACHE_TTL);

		return $answer;
	}

	/**
	 * Decode an answer from sfsapi(), the way the blocking check reads it
	 *
	 * @param mixed $json What sfsapi() returned
	 * @return array|null The answer, or null when Stop Forum Spam couldn't be reached
	 */
	public static function decode($json)
	{
		$answer = is_string($json) ? json_decode($json, true) : null;

		if (!is_array($answer) || isset($answer[sfsapi::CURL_ERROR_KEY]) || empty($answer['success']))
		{
			return null;
		}

		return $answer;
	}
}
