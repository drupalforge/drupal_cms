<?php

namespace DrupalForge\Installer;

use Drupal\Core\Recipe\InputCollectorInterface;
use Drupal\Core\Recipe\Recipe;
use Drupal\Core\Recipe\RecipeAppliedEvent;
use Drupal\Core\Recipe\RecipeRunner;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\drupal_cms_installer\Form\SiteTemplateForm;
use Drupal\drupal_cms_installer\OperationTracker;
use Drupal\drupal_cms_installer\SiteTemplate;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Queues and resumes the AI recipe during site template installation.
 */
final class RecipeSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [RecipeAppliedEvent::class => 'onRecipeApplied'];
  }

  /**
   * Queues the AI recipe after the selected site template is applied.
   *
   * @param \Drupal\Core\Recipe\RecipeAppliedEvent $event
   *   The event for the recipe that was applied.
   */
  public function onRecipeApplied(RecipeAppliedEvent $event): void {
    $template = \Drupal::state()->get(SiteTemplateForm::STATE_KEY);
    if (!$template instanceof SiteTemplate) {
      return;
    }
    // Ignore events for nested or unrelated recipes; compare canonical paths
    // because the same recipe may be referenced by different paths.
    $template_path = realpath($template->getPath());
    if ($template_path === FALSE || $template_path !== realpath($event->recipe->path)) {
      return;
    }
    // Only append AI to an active installer batch, not a standalone recipe.
    $current_batch = &batch_get();
    if (empty($current_batch['id'])) {
      return;
    }
    $batch = self::buildBatch();
    if ($batch) {
      batch_set($batch);
    }
  }

  /**
   * Builds a tracked batch for any remaining AI recipe operations.
   *
   * @return array
   *   A batch definition, or an empty array if the recipe is complete.
   */
  public static function buildBatch(): array {
    $recipe = Recipe::createFromDirectory(\Drupal::root() . '/../recipes/drupal_cms_ai');
    $tracker = \Drupal::service(OperationTracker::class);
    // The recipe's final event indicates it was already applied, including
    // when it was applied as part of the selected site template.
    $recipe_applied = [[RecipeRunner::class, 'triggerEvent'], [$recipe]];
    if ($tracker->isComplete($recipe_applied)) {
      return [];
    }

    // Select amazee.ai as the AI provider and use defaults for other inputs.
    $recipe->input->collectAll(new class implements InputCollectorInterface {
      /**
       * {@inheritdoc}
       */
      public function collectValue(string $name, DataDefinitionInterface $definition, mixed $default_value): mixed {
        return $name === 'drupal_cms_ai.provider' ? 'amazeeai' : $default_value;
      }
    });

    // Prepare only operations that have not completed in an earlier attempt.
    $operations = array_values($tracker->prepare(RecipeRunner::toBatchOperations($recipe)));
    if (!$operations) {
      return [];
    }
    return [
      'title' => t('Setting up AI'),
      'operations' => $operations,
    ];
  }

}
