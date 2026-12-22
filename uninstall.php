<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
global $wpdb;
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'msas_index');
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'msas_stats_daily');
$wpdb->query('DROP TABLE IF EXISTS '.$wpdb->prefix.'msas_stats_queries');
foreach(['msas_options','msas_state','msas_lock','msas_analytics_options','msas_analytics_schema'] as $option) delete_option($option);
wp_clear_scheduled_hook('msas_index_batch');
wp_clear_scheduled_hook('msas_daily_index');
