<?php
/**
 * Recent Posts for MyBB 1.8
 * Created by Beyondchat Team
 * Licence: LGPL-3.0
 */

define('IN_MYBB', 1);
define('THIS_SCRIPT', 'recentposts.php');

$templatelist = "recentposts,recentposts_post,recentposts_empty,postbit,postbit_classic,postbit_author_user,postbit_author_guest,postbit_avatar,postbit_find,postbit_pm,postbit_www,postbit_email";
$templatelist .= ",postbit_edit,postbit_quote,postbit_report,postbit_editedby,postbit_editedby_editreason,postbit_iplogged_show,postbit_iplogged_hiden,postbit_profilefield,postbit_profilefield_multiselect,postbit_profilefield_multiselect_value";
$templatelist .= ",postbit_attachments,postbit_attachments_attachment,postbit_attachments_thumbnails,postbit_attachments_thumbnails_thumbnail,postbit_attachments_images,postbit_attachments_images_image,postbit_attachments_attachment_unapproved,attachment_icon";
$templatelist .= ",postbit_status,postbit_ignored,postbit_multiquote,postbit_userstar,postbit_reputation_formatted_link,postbit_warninglevel_formatted,postbit_quickrestore,postbit_quickdelete,postbit_purgespammer";
$templatelist .= ",postbit_posturl,postbit_icon,postbit_gotopost,postbit_rep_button,postbit_warninglevel,postbit_deleted_member,postbit_away,postbit_warn,postbit_reputation,postbit_deleted,postbit_offline,postbit_online,postbit_signature,postbit_groupimage,postbit_editreason";
$templatelist .= ",multipage,multipage_breadcrumb,multipage_end,multipage_jump_page,multipage_nextpage,multipage_page,multipage_page_current,multipage_page_link_current,multipage_prevpage,multipage_start";

require_once './global.php';
require_once MYBB_ROOT.'inc/functions_post.php';
require_once MYBB_ROOT.'inc/class_parser.php';
$parser = new postParser;

$lang->load('showthread');
$lang->load('recentposts');

$plugins_cache = $cache->read('plugins');
if(empty($plugins_cache['active']['recentposts']) || empty($mybb->settings['recentposts_enabled']))
{
	error($lang->recentposts_disabled);
}

if($mybb->usergroup['canview'] != 1)
{
	error_no_permission();
}

add_breadcrumb($lang->recentposts, 'recentposts.php');

$plugins->run_hooks('recentposts_start');

// Which posts may this visitor see?
$where = "p.visible='1' AND t.visible='1'";

$unviewable = get_unviewable_forums(true);
if($unviewable)
{
	$where .= " AND t.fid NOT IN ({$unviewable})";
}

$inactive = get_inactive_forums();
if($inactive)
{
	$where .= " AND t.fid NOT IN ({$inactive})";
}

$excluded = trim((string)$mybb->settings['recentposts_exclude']);
if($excluded == '-1')
{
	$where .= " AND 1=0";
}
else if($excluded != '')
{
	$excluded_fids = array_filter(array_map('intval', explode(',', $excluded)));
	if($excluded_fids)
	{
		$where .= " AND t.fid NOT IN (".implode(',', $excluded_fids).")";
	}
}

$own_only = array();
$all_permissions = forum_permissions();
if(is_array($all_permissions))
{
	foreach($all_permissions as $perm_fid => $perms)
	{
		if(!empty($perms['canonlyviewownthreads']))
		{
			$own_only[] = (int)$perm_fid;
		}
	}
}
if($own_only)
{
	$own_only = implode(',', $own_only);
	if($mybb->user['uid'])
	{
		$where .= " AND (t.fid NOT IN ({$own_only}) OR t.uid='".(int)$mybb->user['uid']."')";
	}
	else
	{
		$where .= " AND t.fid NOT IN ({$own_only})";
	}
}

$maxdays = (int)$mybb->settings['recentposts_maxdays'];
if($maxdays > 0)
{
	$where .= " AND p.dateline > '".(TIME_NOW - $maxdays * 86400)."'";
}

// Paging
$perpage = (int)$mybb->settings['recentposts_perpage'];
if($perpage < 1 || $perpage > 50)
{
	$perpage = 10;
}

$query = $db->query("
	SELECT COUNT(p.pid) AS total
	FROM ".TABLE_PREFIX."posts p
	INNER JOIN ".TABLE_PREFIX."threads t ON (t.tid=p.tid)
	WHERE {$where}
");
$total = (int)$db->fetch_field($query, 'total');

$pages = max(1, (int)ceil($total / $perpage));
$current_page = $mybb->get_input('page', MyBB::INPUT_INT);
if($current_page < 1)
{
	$current_page = 1;
}
if($current_page > $pages)
{
	$current_page = $pages;
}
$start = ($current_page - 1) * $perpage;

$multipage = multipage($total, $perpage, $current_page, 'recentposts.php');

$pids = array();
if($total > 0)
{
	$query = $db->query("
		SELECT p.pid
		FROM ".TABLE_PREFIX."posts p
		INNER JOIN ".TABLE_PREFIX."threads t ON (t.tid=p.tid)
		WHERE {$where}
		ORDER BY p.dateline DESC, p.pid DESC
		LIMIT {$start}, {$perpage}
	");
	while($row = $db->fetch_array($query))
	{
		$pids[] = (int)$row['pid'];
	}
}

$posts = '';
if($pids)
{
	$pid_list = implode(',', $pids);

	// Attachments
	$attachcache = array();
	if($mybb->settings['enableattachments'] == 1)
	{
		$query = $db->simple_select('attachments', '*', "pid IN ({$pid_list})");
		while($attachment = $db->fetch_array($query))
		{
			$attachcache[$attachment['pid']][$attachment['aid']] = $attachment;
		}
	}

	// Full post rows, the same way showthread.php loads them
	$post_rows = array();
	$tids = array();
	$query = $db->query("
		SELECT u.*, u.username AS userusername, p.*, f.*, r.reporters, eu.username AS editusername
		FROM ".TABLE_PREFIX."posts p
		LEFT JOIN ".TABLE_PREFIX."reportedcontent r ON (r.id=p.pid AND r.type='post' AND r.reportstatus != 1)
		LEFT JOIN ".TABLE_PREFIX."users u ON (u.uid=p.uid)
		LEFT JOIN ".TABLE_PREFIX."userfields f ON (f.ufid=u.uid)
		LEFT JOIN ".TABLE_PREFIX."users eu ON (eu.uid=p.edituid)
		WHERE p.pid IN ({$pid_list})
		ORDER BY p.dateline DESC, p.pid DESC
	");
	while($row = $db->fetch_array($query))
	{
		$post_rows[] = $row;
		$tids[(int)$row['tid']] = (int)$row['tid'];
	}

	$thread_cache = array();
	$query = $db->simple_select('threads', '*', 'tid IN ('.implode(',', $tids).')');
	while($row = $db->fetch_array($query))
	{
		$thread_cache[(int)$row['tid']] = $row;
	}

	foreach($post_rows as $row)
	{
		if(empty($thread_cache[(int)$row['tid']]))
		{
			continue;
		}

		// build_postbit() reads these globals, as on showthread.php
		$thread = $thread_cache[(int)$row['tid']];
		$tid = (int)$thread['tid'];
		$fid = (int)$thread['fid'];
		$forum = get_forum($fid);
		$forumpermissions = forum_permissions($fid);
		$ismod = false;
		$page = 1;

		// Position of the post in its thread, for the #number and first-post buttons
		if($thread['firstpost'] == $row['pid'])
		{
			$position = 1;
		}
		else
		{
			$dateline = (int)$row['dateline'];
			$count_query = $db->simple_select('posts', 'COUNT(pid) AS position', "tid='{$tid}' AND visible='1' AND (dateline < '{$dateline}' OR (dateline = '{$dateline}' AND pid <= '".(int)$row['pid']."'))");
			$position = max(2, (int)$db->fetch_field($count_query, 'position'));
		}
		$postcounter = $position - 1;

		$rp_pid = (int)$row['pid'];
		$rp_post_link = get_post_link($rp_pid, $tid).'#pid'.$rp_pid;
		$rp_thread_link = get_thread_link($tid);
		$rp_thread_subject = htmlspecialchars_uni($parser->parse_badwords($thread['subject']));
		$rp_forum_link = get_forum_link($fid);
		$rp_forum_name = htmlspecialchars_uni(strip_tags($forum['name']));
		$rp_prefix = '';
		if($thread['prefix'])
		{
			$prefix = build_prefixes($thread['prefix']);
			if(!empty($prefix['displaystyle']))
			{
				$rp_prefix = $prefix['displaystyle'].'&nbsp;';
			}
		}

		$post = $row;
		$postbit = build_postbit($post);
		eval('$posts .= "'.$templates->get('recentposts_post').'";');
	}
}

if($posts == '')
{
	eval('$posts = "'.$templates->get('recentposts_empty').'";');
}

$plugins->run_hooks('recentposts_end');

eval('$recentposts = "'.$templates->get('recentposts').'";');
output_page($recentposts);
