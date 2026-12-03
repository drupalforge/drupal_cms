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
 * Queues and resumes AI recipe setup during site template installation.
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
   * Builds a tracked batch for any remaining AI recipe and cleanup operations.
   *
   * @return array
   *   A batch definition, or an empty array if the recipe and cleanup are
   *   complete.
   */
  public static function buildBatch(): array {
    $recipe = Recipe::createFromDirectory(\Drupal::root() . '/../recipes/drupal_cms_ai');
    $tracker = \Drupal::service(OperationTracker::class);
    // The recipe's final event indicates it was already applied, including
    // when it was applied as part of the selected site template.
    $recipe_applied = [[RecipeRunner::class, 'triggerEvent'], [$recipe]];
    $operations = [];
    if (!$tracker->isComplete($recipe_applied)) {
      // Select amazee.ai as the AI provider and use defaults for other inputs.
      $recipe->input->collectAll(new class implements InputCollectorInterface {
        /**
         * {@inheritdoc}
         */
        public function collectValue(string $name, DataDefinitionInterface $definition, mixed $default_value): mixed {
          return $name === 'drupal_cms_ai.provider' ? 'amazeeai' : $default_value;
        }
      });
      $operations = RecipeRunner::toBatchOperations($recipe);
    }

    // Clear the chatbot consent status only after all recipe operations finish.
    $operations[] = [[self::class, 'clearDeepchatStatus'], []];
    $operations = array_values($tracker->prepare($operations));
    if (!$operations) {
      return [];
    }
    return [
      'title' => t('Setting up AI'),
      'operations' => $operations,
    ];
  }

  /**
   * Removes the AI chatbot consent status after recipe application.
   *
   * @param array $context
   *   The batch context.
   */
  public static function clearDeepchatStatus(array &$context): void {
    \Drupal::configFactory()
      ->getEditable('klaro.klaro_app.deepchat')
      ->clear('status')
      ->save();
  }

}
