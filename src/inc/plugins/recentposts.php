<?php
/**
 * Recent Posts for MyBB 1.8
 * Created by Beyondchat Team
 * Licence: LGPL-3.0
 */

if(!defined('IN_MYBB'))
{
	die('Direct initialization of this file is not allowed.');
}

$plugins->add_hook('global_start', 'recentposts_global_start');
$plugins->add_hook('global_intermediate', 'recentposts_menu');
$plugins->add_hook('fetch_wol_activity_end', 'recentposts_wol_activity');
$plugins->add_hook('build_friendly_wol_location_end', 'recentposts_wol_location');

function recentposts_info()
{
	return array(
		'name'          => 'Recent Posts',
		'description'   => 'A page that shows the newest posts from every forum, in full, the way a thread shows them.',
		'website'       => '',
		'author'        => 'Beyondchat Team',
		'authorsite'    => '',
		'version'       => '1.0.b1',
		'codename'      => 'recentposts',
		'compatibility' => '18*'
	);
}

function recentposts_templates()
{
	return array(
		'recentposts' => '<html>
<head>
<title>{$mybb->settings[\'bbname\']} - {$lang->recentposts}</title>
{$headerinclude}
<script type="text/javascript">
<!--
	var quickdelete_confirm = "{$lang->quickdelete_confirm}";
	var quickrestore_confirm = "{$lang->quickrestore_confirm}";
	var allowEditReason = "{$mybb->settings[\'alloweditreason\']}";
	var thread_deleted = "";
	var visible_replies = "0";
	lang.save_changes = "{$lang->save_changes}";
	lang.cancel_edit = "{$lang->cancel_edit}";
	lang.quick_edit_update_error = "{$lang->quick_edit_update_error}";
	lang.quick_reply_post_error = "{$lang->quick_reply_post_error}";
	lang.quick_delete_error = "{$lang->quick_delete_error}";
	lang.quick_delete_success = "{$lang->quick_delete_success}";
	lang.quick_delete_thread_success = "{$lang->quick_delete_thread_success}";
	lang.quick_restore_error = "{$lang->quick_restore_error}";
	lang.quick_restore_success = "{$lang->quick_restore_success}";
	lang.editreason = "{$lang->postbit_editreason}";
	lang.post_deleted_error = "{$lang->post_deleted_error}";
// -->
</script>
<script type="text/javascript" src="{$mybb->asset_url}/jscripts/report.js"></script>
<script src="{$mybb->asset_url}/jscripts/jeditable/jeditable.min.js"></script>
<script type="text/javascript" src="{$mybb->asset_url}/jscripts/thread.js"></script>
</head>
<body>
	{$header}
	<div class="float_left">
		{$multipage}
	</div>
	<br class="clear" />
	<table border="0" cellspacing="{$theme[\'borderwidth\']}" cellpadding="{$theme[\'tablespace\']}" class="tborder tfixed clear">
		<tr>
			<td class="thead"><strong>{$lang->recentposts}</strong></td>
		</tr>
		<tr><td id="posts_container">
			<div id="posts">
				{$posts}
			</div>
		</td></tr>
	</table>
	<div class="float_left">
		{$multipage}
	</div>
	<br class="clear" />
	{$footer}
</body>
</html>',
		'recentposts_post' => '<div class="tcat recentposts_thread" id="recentposts_thread_{$rp_pid}">
	<div class="float_right smalltext"><a href="{$rp_post_link}">{$lang->recentposts_view_in_thread}</a></div>
	{$lang->recentposts_thread} {$rp_prefix}<a href="{$rp_thread_link}"><strong>{$rp_thread_subject}</strong></a> {$lang->recentposts_in_forum} <a href="{$rp_forum_link}">{$rp_forum_name}</a>
</div>
{$postbit}',
		'recentposts_empty' => '<div class="trow1" style="padding: 10px;">{$lang->recentposts_none}</div>',
		'recentposts_menu' => '<li><a href="{$mybb->settings[\'bburl\']}/recentposts.php" class="recentposts">{$lang->recentposts}</a></li>'
	);
}

function recentposts_install()
{
	global $db;

	recentposts_uninstall();

	$gid = $db->insert_query('settinggroups', array(
		'name'        => 'recentposts',
		'title'       => 'Recent Posts',
		'description' => 'Settings for the Recent Posts page.',
		'disporder'   => 50,
		'isdefault'   => 0
	));

	$settings = array(
		'recentposts_enabled' => array(
			'title'       => 'Turn the page on',
			'description' => 'Show the Recent Posts page (recentposts.php).',
			'optionscode' => 'yesno',
			'value'       => 1
		),
		'recentposts_perpage' => array(
			'title'       => 'Posts per page',
			'description' => 'How many posts each page shows (1 to 50).',
			'optionscode' => 'numeric',
			'value'       => 10
		),
		'recentposts_maxdays' => array(
			'title'       => 'Maximum age (days)',
			'description' => 'Only show posts from the last this many days. 0 shows all posts.',
			'optionscode' => 'numeric',
			'value'       => 0
		),
		'recentposts_exclude' => array(
			'title'       => 'Excluded forums',
			'description' => 'Posts from these forums never show on the page.',
			'optionscode' => 'forumselect',
			'value'       => ''
		),
		'recentposts_menulink' => array(
			'title'       => 'Header link',
			'description' => 'Show a Recent Posts link in the header menu.',
			'optionscode' => 'yesno',
			'value'       => 1
		)
	);

	$order = 1;
	foreach($settings as $name => $setting)
	{
		$db->insert_query('settings', array(
			'name'        => $name,
			'title'       => $db->escape_string($setting['title']),
			'description' => $db->escape_string($setting['description']),
			'optionscode' => $db->escape_string($setting['optionscode']),
			'value'       => $db->escape_string($setting['value']),
			'disporder'   => $order++,
			'gid'         => (int)$gid
		));
	}
	rebuild_settings();

	$db->insert_query('templategroups', array(
		'prefix' => 'recentposts',
		'title'  => 'Recent Posts',
		'isdefault' => 0
	));

	foreach(recentposts_templates() as $title => $template)
	{
		$db->insert_query('templates', array(
			'title'    => $title,
			'template' => $db->escape_string($template),
			'sid'      => -2,
			'version'  => '1800',
			'dateline' => TIME_NOW
		));
	}
}

function recentposts_is_installed()
{
	global $db;

	$query = $db->simple_select('settinggroups', 'gid', "name='recentposts'");
	return (bool)$db->num_rows($query);
}

function recentposts_uninstall()
{
	global $db;

	$query = $db->simple_select('settinggroups', 'gid', "name='recentposts'");
	while($gid = $db->fetch_field($query, 'gid'))
	{
		$db->delete_query('settings', "gid='".(int)$gid."'");
	}
	$db->delete_query('settinggroups', "name='recentposts'");
	$db->delete_query('settings', "name LIKE 'recentposts_%'");
	rebuild_settings();

	$db->delete_query('templategroups', "prefix='recentposts'");
	$db->delete_query('templates', "title='recentposts' OR title LIKE 'recentposts_%'");
}

function recentposts_activate()
{
	require_once MYBB_ROOT.'inc/adminfunctions_templates.php';

	recentposts_deactivate();
	find_replace_templatesets('header', '#'.preg_quote('{$menu_portal}').'#', '{$menu_portal}{$recentposts_menu}');
	// Headers without a portal link: put it before the search link instead
	find_replace_templatesets('header', '#^(?!.*\{\$recentposts_menu\})(.*?)'.preg_quote('{$menu_search}').'#s', '$1{$recentposts_menu}{$menu_search}');
}

function recentposts_deactivate()
{
	require_once MYBB_ROOT.'inc/adminfunctions_templates.php';

	find_replace_templatesets('header', '#'.preg_quote('{$recentposts_menu}').'#', '', 0);
}

function recentposts_global_start()
{
	global $templatelist, $lang;

	if(isset($templatelist))
	{
		$templatelist .= ',recentposts_menu';
	}
	$lang->load('recentposts');
}

function recentposts_menu()
{
	global $mybb, $templates, $lang, $recentposts_menu;

	$recentposts_menu = '';
	if(!empty($mybb->settings['recentposts_enabled']) && !empty($mybb->settings['recentposts_menulink']))
	{
		eval('$recentposts_menu = "'.$templates->get('recentposts_menu').'";');
	}
}

function recentposts_wol_activity($user_activity)
{
	if(isset($user_activity['location']) && strpos($user_activity['location'], 'recentposts.php') !== false)
	{
		$user_activity['activity'] = 'recentposts';
	}
	return $user_activity;
}

function recentposts_wol_location(&$plugin_array)
{
	global $lang, $mybb;

	if($plugin_array['user_activity']['activity'] == 'recentposts')
	{
		$lang->load('recentposts');
		$plugin_array['location_name'] = $lang->sprintf($lang->recentposts_viewing, $mybb->settings['bburl'].'/recentposts.php');
	}
}
