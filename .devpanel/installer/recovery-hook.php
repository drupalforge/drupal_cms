<?php

/**
 * @file
 * Conditionally defines the Drupal CMS installer's install-tasks hook.
 */

use DrupalForge\Installer\RecipeSubscriber;

if (!function_exists('drupal_cms_installer_install_tasks')) {
  /**
   * Implements hook_install_tasks() for the Drupal CMS installer profile.
   *
   * Adds a separate batch task that resumes tracked AI recipe operations after
   * the selected site template has been applied. RecipeSubscriber::buildBatch()
   * returns no batch when recovery is unnecessary.
   *
   * @todo Support Drupal 11.5's profile TasksInterface. Core discovers the
   *   profile's Install\Tasks class and resolves it through the class resolver.
   *   A non-empty getTasks() result takes precedence over this procedural hook.
   *   Decorate the class resolver only for that profile class and wrap its
   *   TasksInterface instance. Delegate getTasks() unchanged, so an empty
   *   result still allows core's procedural fallback. Delegate alter() first,
   *   then insert the recovery task before install_finished if it is not
   *   already present. When there is no Tasks class, leave the procedural
   *   fallback unchanged. Test non-empty and empty getTasks(), the original
   *   alter(), existing procedural hooks, task ordering, and recovery after an
   *   interrupted batch. See https://www.drupal.org/node/3623397.
   *
   * @return array
   *   The AI recipe recovery task definition.
   */
  function drupal_cms_installer_install_tasks(): array {
    return [
      'drupalforge_ai_recipe_recovery' => [
        'display_name' => t('Resume AI setup if needed'),
        'type' => 'batch',
        'function' => [RecipeSubscriber::class, 'buildBatch'],
      ],
    ];
  }
}
