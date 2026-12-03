<?php

namespace DrupalForge\Installer;

use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Decorates the module handler to register AI setup recovery.
 */
final class ModuleHandler implements ModuleHandlerInterface {

  /**
   * Whether this handler has attempted to register recovery.
   *
   * @var bool
   */
  private bool $recoveryRegistered = FALSE;

  public function __construct(
    private readonly ModuleHandlerInterface $inner,
    private readonly string $root,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function loadAll() {
    $result = $this->inner->loadAll();
    $this->registerRecovery();
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function reload() {
    $result = $this->inner->reload();
    $this->registerRecovery();
    return $result;
  }

  /**
   * Adds recovery after the selected profile has loaded.
   *
   * Assumes the Drupal CMS installer profile is selected and loaded.
   */
  private function registerRecovery(): void {
    global $install_state;
    // Do not reset a recovery batch started later in this request.
    if ($this->recoveryRegistered) {
      return;
    }

    $profile = $install_state['profiles']['drupal_cms_installer'];
    $directory = $this->root . '/' . $profile->getPath();
    $install_file = $directory . '/drupal_cms_installer.install';
    // Load the profile's .install file to detect a hook implemented there,
    // as well as one already loaded from the .profile file.
    if (is_file($install_file)) {
      include_once $install_file;
    }

    require_once __DIR__ . '/../recovery-hook.php';
    $this->recoveryRegistered = TRUE;
    // Once state is available, clear install_current_batch (the running task's
    // callable) when no batch ID is present. Core otherwise treats the batch as
    // complete, even if interrupted. Recovery can then rerun, skipping completed
    // operations via its tracker.
    if (!empty($install_state['base_system_verified']) && !array_key_exists('id', $_GET) && \Drupal::state()->get('install_current_batch') === [RecipeSubscriber::class, 'buildBatch']) {
      \Drupal::state()->delete('install_current_batch');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function load($name) {
    return $this->inner->load($name);
  }

  /**
   * {@inheritdoc}
   */
  public function isLoaded() {
    return $this->inner->isLoaded();
  }

  /**
   * {@inheritdoc}
   */
  public function getModuleList() {
    return $this->inner->getModuleList();
  }

  /**
   * {@inheritdoc}
   */
  public function getModule($name) {
    return $this->inner->getModule($name);
  }

  /**
   * {@inheritdoc}
   */
  public function setModuleList(array $module_list = []) {
    return $this->inner->setModuleList($module_list);
  }

  /**
   * {@inheritdoc}
   */
  public function addModule($name, $path) {
    return $this->inner->addModule($name, $path);
  }

  /**
   * {@inheritdoc}
   */
  public function addProfile($name, $path) {
    return $this->inner->addProfile($name, $path);
  }

  /**
   * {@inheritdoc}
   */
  public function buildModuleDependencies(array $modules) {
    return $this->inner->buildModuleDependencies($modules);
  }

  /**
   * {@inheritdoc}
   */
  public function moduleExists($module) {
    return $this->inner->moduleExists($module);
  }

  /**
   * {@inheritdoc}
   */
  public function loadAllIncludes($type, $name = NULL) {
    return $this->inner->loadAllIncludes($type, $name);
  }

  /**
   * {@inheritdoc}
   */
  public function loadInclude($module, $type, $name = NULL) {
    return $this->inner->loadInclude($module, $type, $name);
  }

  /**
   * {@inheritdoc}
   */
  public function getHookInfo() {
    return $this->inner->getHookInfo();
  }

  /**
   * {@inheritdoc}
   */
  public function writeCache() {
    return $this->inner->writeCache();
  }

  /**
   * {@inheritdoc}
   */
  public function resetImplementations() {
    return $this->inner->resetImplementations();
  }

  /**
   * {@inheritdoc}
   */
  public function hasImplementations(string $hook, $modules = NULL): bool {
    return $this->inner->hasImplementations($hook, $modules);
  }

  /**
   * {@inheritdoc}
   */
  public function invokeAllWith(string $hook, callable $callback): void {
    $this->inner->invokeAllWith($hook, $callback);
  }

  /**
   * {@inheritdoc}
   */
  public function invoke($module, $hook, array $args = []) {
    return $this->inner->invoke($module, $hook, $args);
  }

  /**
   * {@inheritdoc}
   */
  public function invokeAll($hook, array $args = []) {
    return $this->inner->invokeAll($hook, $args);
  }

  /**
   * {@inheritdoc}
   */
  public function invokeDeprecated($description, $module, $hook, array $args = []) {
    return $this->inner->invokeDeprecated($description, $module, $hook, $args);
  }

  /**
   * {@inheritdoc}
   */
  public function invokeAllDeprecated($description, $hook, array $args = []) {
    return $this->inner->invokeAllDeprecated($description, $hook, $args);
  }

  /**
   * {@inheritdoc}
   */
  public function alter($type, &$data, &$context1 = NULL, &$context2 = NULL) {
    return $this->inner->alter($type, $data, $context1, $context2);
  }

  /**
   * {@inheritdoc}
   */
  public function alterDeprecated($description, $type, &$data, &$context1 = NULL, &$context2 = NULL) {
    return $this->inner->alterDeprecated($description, $type, $data, $context1, $context2);
  }

  /**
   * {@inheritdoc}
   */
  public function getModuleDirectories() {
    return $this->inner->getModuleDirectories();
  }

  /**
   * {@inheritdoc}
   */
  public function getName($module) {
    return $this->inner->getName($module);
  }

}
