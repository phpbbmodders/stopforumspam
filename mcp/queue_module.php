<?php
/**
 *
 * Stop Forum Spam extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\mcp;

use phpbbmodders\stopforumspam\core\sfsqueue;

/**
* MCP module: the posts Stop Forum Spam held for approval
*
* Lists the held posts in the forums where the moderator can approve posts,
* with the scores that held them. Approve and Disapprove use phpBB's own
* approval queue code, so they work exactly as they do there, including the
* "Report the poster to Stop Forum Spam" box when disapproving.
*/
class queue_module
{
	/** @var string */
	public $u_action;

	/** @var string */
	public $tpl_name;

	/** @var string */
	public $page_title;

	/**
	 * @param string $id   Module id
	 * @param string $mode Module mode
	 * @return void
	 */
	public function main($id, $mode)
	{
		global $auth, $config, $db, $phpbb_container, $phpbb_root_path, $phpEx, $request, $template;

		$language = $phpbb_container->get('language');
		$language->add_lang('sfs_mcp', 'phpbbmodders/stopforumspam');
		$language->add_lang('mcp');

		// Buttons are named action[approve] and action[disapprove]; the
		// confirm screen sends action back as a plain value
		$action = $request->variable('action', '');
		$action_ary = $request->variable('action', ['' => '']);
		if (count($action_ary))
		{
			$action = key($action_ary);
		}

		if ($action === 'approve' || $action === 'disapprove')
		{
			$post_id_list = array_filter($request->variable('post_id_list', [0]));
			if (empty($post_id_list))
			{
				trigger_error('NO_POST_SELECTED');
			}

			if (!class_exists('mcp_queue'))
			{
				include($phpbb_root_path . 'includes/mcp/mcp_queue.' . $phpEx);
			}

			if ($action === 'approve')
			{
				\mcp_queue::approve_posts('approve', $post_id_list, $id, $mode);
			}
			else
			{
				// phpBB 3.3's disapprove code needs the messenger class loaded
				if (!class_exists('messenger') && is_file($phpbb_root_path . 'includes/functions_messenger.' . $phpEx))
				{
					include($phpbb_root_path . 'includes/functions_messenger.' . $phpEx);
				}
				\mcp_queue::disapprove_posts($post_id_list, $id, $mode);
			}
		}

		$this->tpl_name = '@phpbbmodders_stopforumspam/sfs_mcp_queue';
		$this->page_title = 'MCP_SFS_QUEUE_POSTS';

		$queue_table = $phpbb_container->getParameter('core.table_prefix') . 'sfs_queue';
		$forum_ids = array_map('intval', array_keys($auth->acl_getf('m_approve', true)));
		$start = max(0, $request->variable('start', 0));
		$per_page = max(1, (int) $config['topics_per_page']);
		$total = 0;

		if ($forum_ids)
		{
			$sql_where = 'p.post_id = q.post_id
				AND p.post_visibility = ' . ITEM_UNAPPROVED . '
				AND ' . $db->sql_in_set('p.forum_id', $forum_ids);

			$sql = 'SELECT COUNT(q.post_id) AS total
				FROM ' . $queue_table . ' q, ' . POSTS_TABLE . " p
				WHERE $sql_where";
			$result = $db->sql_query($sql);
			$total = (int) $db->sql_fetchfield('total');
			$db->sql_freeresult($result);

			$pagination = $phpbb_container->get('pagination');
			$start = $pagination->validate_start($start, $per_page, $total);

			$sql = 'SELECT q.*, p.forum_id, p.topic_id, p.post_subject, p.poster_id, p.post_username, p.poster_ip,
					u.username, u.user_colour, f.forum_name
				FROM ' . $queue_table . ' q
				INNER JOIN ' . POSTS_TABLE . ' p ON (p.post_id = q.post_id)
				LEFT JOIN ' . USERS_TABLE . ' u ON (u.user_id = p.poster_id)
				LEFT JOIN ' . FORUMS_TABLE . ' f ON (f.forum_id = p.forum_id)
				WHERE p.post_visibility = ' . ITEM_UNAPPROVED . '
					AND ' . $db->sql_in_set('p.forum_id', $forum_ids) . '
				ORDER BY q.queue_time DESC, q.post_id DESC';
			$result = $db->sql_query_limit($sql, $per_page, $start);

			$user = $phpbb_container->get('user');
			while ($row = $db->sql_fetchrow($result))
			{
				$forum_id = (int) $row['forum_id'];
				$post_id = (int) $row['post_id'];
				$is_down = ($row['queue_reason'] === sfsqueue::REASON_DOWN);

				$template->assign_block_vars('held', [
					'POST_ID'		=> $post_id,
					'POST_SUBJECT'	=> ($row['post_subject'] !== '') ? $row['post_subject'] : $language->lang('NO_SUBJECT'),
					'FORUM_NAME'	=> $row['forum_name'],
					'POSTER'		=> get_username_string('full', (int) $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']),
					'POSTER_IP'		=> $auth->acl_get('m_info', $forum_id) ? $row['poster_ip'] : '',
					'HELD_TIME'		=> $user->format_date((int) $row['queue_time']),
					'REASON'		=> $language->lang($is_down ? 'SFS_QUEUE_REASON_DOWN' : 'SFS_QUEUE_REASON_SCORE'),
					'S_DOWN'		=> $is_down,
					'USERNAME_SCORE'	=> $this->field_text($language, $row, 'username', sfsqueue::CHECKED_USERNAME),
					'EMAIL_SCORE'		=> $this->field_text($language, $row, 'email', sfsqueue::CHECKED_EMAIL),
					'IP_SCORE'			=> $this->field_text($language, $row, 'ip', sfsqueue::CHECKED_IP),

					'U_DETAILS'		=> append_sid("{$phpbb_root_path}mcp.$phpEx", "i=queue&amp;mode=approve_details&amp;f=$forum_id&amp;p=$post_id"),
					'U_FORUM'		=> append_sid("{$phpbb_root_path}viewforum.$phpEx", "f=$forum_id"),
				]);
			}
			$db->sql_freeresult($result);

			$pagination->generate_template_pagination($this->u_action, 'pagination', 'start', $total, $per_page, $start);
		}

		$template->assign_vars([
			'TOTAL_HELD'	=> $language->lang('SFS_QUEUE_TOTAL', $total),
			'U_ACTION'		=> $this->u_action . ($start ? '&amp;start=' . $start : ''),
		]);
	}

	/**
	 * Describe one field's score for the list
	 *
	 * @param \phpbb\language\language $language
	 * @param array  $row   The held post's row
	 * @param string $field username, email or ip
	 * @param int    $bit   The field's CHECKED_* bit
	 * @return string
	 */
	protected function field_text($language, array $row, $field, $bit)
	{
		if (!((int) $row['queue_checked'] & $bit))
		{
			return $language->lang('SFS_QUEUE_NOT_CHECKED');
		}

		$frequency = (int) $row[$field . '_freq'];
		$confidence = (float) $row[$field . '_conf'];

		if (!$frequency && !$confidence)
		{
			return $language->lang('SFS_QUEUE_NOT_LISTED');
		}

		return $language->lang('SFS_QUEUE_SCORE', sfsqueue::format_confidence($confidence), $frequency);
	}
}
