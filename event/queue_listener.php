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

use phpbb\user;
use phpbbmodders\stopforumspam\core\sfsqueue;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Sends suspected spam to the approval queue.
 *
 * New topics and replies from guests and newly registered members are
 * checked just before they are saved; a held post is saved unapproved, so it
 * goes into phpBB's normal approval queue as well as this extension's MCP
 * list. Edits aren't checked. The list forgets a post once it is approved,
 * disapproved or deleted.
 */
class queue_listener implements EventSubscriberInterface
{
	/** @var user */
	protected $user;

	/** @var sfsqueue */
	protected $sfsqueue;

	/** @var array|null The post being held: check() result, username and email */
	protected $held;

	public function __construct(user $user, sfsqueue $sfsqueue)
	{
		$this->user = $user;
		$this->sfsqueue = $sfsqueue;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.posting_modify_submit_post_before'	=> 'check_new_post',
			'core.posting_modify_submit_post_after'		=> 'record_held_post',
			'core.approve_posts_after'					=> 'forget_approved_posts',
			'core.approve_topics_after'					=> 'forget_approved_topics',
			'core.disapprove_posts_after'				=> 'forget_disapproved_posts',
			'core.delete_posts_after'					=> 'forget_deleted_posts',
		];
	}

	/**
	 * Save a new topic or reply unapproved when Stop Forum Spam suspects it
	 *
	 * @param \phpbb\event\data $event
	 * @return void
	 */
	public function check_new_post($event)
	{
		$this->held = null;

		if (!in_array($event['mode'], ['post', 'reply', 'quote']) || !$this->sfsqueue->applies())
		{
			return;
		}

		if ($this->user->data['user_id'] == ANONYMOUS)
		{
			// The blocking check put the guest's details in post_data
			$username = (string) ($event['post_data']['username'] ?? '');
			$email = (string) ($event['post_data']['email'] ?? '');
		}
		else
		{
			$username = (string) $this->user->data['username'];
			$email = (string) $this->user->data['user_email'];
		}

		$result = $this->sfsqueue->check($username, $this->user->ip, $email);
		if ($result === null)
		{
			return;
		}

		$data = $event['data'];
		$data['force_approved_state'] = ITEM_UNAPPROVED;
		$event['data'] = $data;

		$this->held = ['result' => $result, 'username' => $username, 'email' => $email];
	}

	/**
	 * Add the post just saved to the list of held posts
	 *
	 * @param \phpbb\event\data $event
	 * @return void
	 */
	public function record_held_post($event)
	{
		if ($this->held === null || empty($event['data']['post_id']))
		{
			return;
		}

		$this->sfsqueue->hold((int) $event['data']['post_id'], $this->held['result'], $this->held['username'], $this->held['email']);
		$this->held = null;
	}

	/**
	 * @param \phpbb\event\data $event
	 * @return void
	 */
	public function forget_approved_posts($event)
	{
		$this->sfsqueue->forget(array_keys($event['post_info']));
	}

	/**
	 * @param \phpbb\event\data $event
	 * @return void
	 */
	public function forget_approved_topics($event)
	{
		// Only the first posts: the topics' other held replies are still unapproved
		$this->sfsqueue->forget(array_values((array) $event['first_post_ids']));
	}

	/**
	 * @param \phpbb\event\data $event
	 * @return void
	 */
	public function forget_disapproved_posts($event)
	{
		if ($event['is_disapproving'])
		{
			$this->sfsqueue->forget(array_keys($event['post_info']));
		}
	}

	/**
	 * @param \phpbb\event\data $event
	 * @return void
	 */
	public function forget_deleted_posts($event)
	{
		$this->sfsqueue->forget((array) $event['post_ids']);
	}
}
