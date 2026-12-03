<?php

/**
 * @file
 * DevPanel Drupal settings overrides.
 */

use Drupal\Core\Installer\InstallerKernel;
use Symfony\Component\HttpFoundation\Request;

$databases['default']['default']['database'] = getenv('DB_NAME');
$databases['default']['default']['username'] = getenv('DB_USER');
$databases['default']['default']['password'] = getenv('DB_PASSWORD');
$databases['default']['default']['host'] = getenv('DB_HOST');
$databases['default']['default']['port'] = getenv('DB_PORT');
$databases['default']['default']['driver'] = getenv('DB_DRIVER');
$databases['default']['default']['isolation_level'] = 'READ COMMITTED';
if (empty($settings['hash_salt'])) {
  $settings['hash_salt'] = hash('sha256', serialize($databases));
}
$settings['config_sync_directory'] ??= '../config/sync';
$settings['file_private_path'] ??= $app_root . '/../private';
$realpath = realpath($settings['file_private_path']);
if (!empty($realpath)) {
  $settings['file_private_path'] = $realpath;
}
$settings['trusted_host_patterns'][] = '.*';
$settings['enable_html5_validation'] = FALSE;
$settings['testing_package_manager'] = TRUE;

if (PHP_SAPI === 'cli' && (get_included_files()[0] ?? '') === __DIR__ . '/warm') {
  $settings['container_yamls'][] = __DIR__ . '/warm.services.yml';
}

// Add the Drupal CMS AI recipe to the installer for web requests.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg' && InstallerKernel::installationAttempted()) {
  // Include the subscriber that queues AI after the selected site template.
  require_once __DIR__ . '/installer/src/RecipeSubscriber.php';
  // Include the decorator that registers a task to resume interrupted AI setup.
  require_once __DIR__ . '/installer/src/ModuleHandler.php';
  // Add the service definitions; their classes are included above because they
  // are not autoloaded.
  $settings['container_yamls'][] = __DIR__ . '/installer/services.yml';
}

// When running in a development container, trust reverse proxy headers.
if (getenv('DRUPALFORGE_DEVCONTAINER') && isset($_SERVER['HTTP_X_FORWARDED_HOST'], $_SERVER['REMOTE_ADDR'])) {
  $settings['reverse_proxy'] = TRUE;
  $settings['reverse_proxy_addresses'] = [$_SERVER['REMOTE_ADDR']];
  $settings['reverse_proxy_trusted_headers'] =
    Request::HEADER_X_FORWARDED_HOST |
    Request::HEADER_X_FORWARDED_PROTO |
    Request::HEADER_X_FORWARDED_PORT;
}
