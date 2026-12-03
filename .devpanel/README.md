Files in the `.devpanel` directory control DevPanel deployment for this app.


## Startup scripts

- [`custom_package_installer.sh`](custom_package_installer.sh): Installs
  extra system software. Runs as root. This is called by
  /scripts/apache-start.sh before Apache starts.
- [`init-container.sh`](init-container.sh): Startup for registry mode (a
  DevPanel template setting). Imports a database dump and copies files from the
  image’s app directory to an external volume.
  - [`warm`](warm): Loads any path to build caches. If no path is provided,
    defaults to /.
  - [`warm.serices.yml`](warm.serices.yml): Allows command line cache warming
    to populate user and page caches, which Drupal normally prevents. Enabled
    in `settings.devpanel.php` when `warm` is the CLI entry point.
- [`init.sh`](init.sh): Startup for non-registry mode and image build.
  Supporting files:
  - [`composer_setup.sh`](composer_setup.sh): Generates composer.json and
    composer.lock files. Not needed if you supply these files yourself.
  - [`settings.devpanel.php`](settings.devpanel.php): Settings for running
    Drupal as a DevPanel app.
  - [`drupal-settings.patch`](drupal-settings.patch): Patch for settings.php
    to include settings.devpanel.php. Installed by the post-drupal-scaffold-cmd
    script. Make sure this works with your Composer project.
  - [`install`](install): Runs the interactive installer so unnecessary steps
    can be skipped when installation resumes.
- [`Dockerfile`](Dockerfile): Provides the `COMPOSER_HOME` variable required by
  the Drupal Automatic Updates web UI.

Set `DRUPALFORGE_MAX_ATTEMPTS` to limit the installation and AI recipe loops
to that many total attempts. The default is `2`; set it to `0` for unlimited
attempts.

During web installation, the selected site template queues the AI recipe after
the template is applied. The installer tracks the recipe's batch operations.
To resume an interrupted batch, this integration implements
`hook_install_tasks()` if the profile does not already implement it. Automatic
recovery is not provided if the profile implements its own hook or an
object-oriented task implementation that bypasses the hook. Command-line
installations are unaffected.

To apply a recipe with installer operation tracking from the project root, use
`drush --include=.devpanel/installer/src drupalforge:recipe <recipe-path>`.

## Git integration

- [`config.yml`](config.yml): Defines tasks to run when Git is configured to
  update the app automatically.


## Deployment

- [`re-config.sh`](re-config.sh): Runs when container configuration is
  changed in DevPanel or the app is deployed to a hosting provider.


## Creating a Docker image

- [`create_quickstart.sh`](create_quickstart.sh): Archives the database and
  files for the _Drupal Forge Docker Publish Workflow_ which can be added in
  [GitHub Actions](../../actions).


## Centralized Docker Hub image publishing

The GitHub Actions workflow
[`docker-publish-template`](../.github/workflows/docker-publish-template.yml)
in **this repository** (`drupalforge/drupal_cms`) is the **single source of
truth** for Docker Hub image generation across all Drupal CMS site templates.

### How it works

1. A `get-templates` job fetches the canonical template list from the
   Drupal CMS project:

   ```
   https://git.drupalcode.org/api/v4/projects/204857/repository/files/site-templates.yml/raw?ref=HEAD
   ```

   The job fails if the remote file is unreachable. Templates with a set
   `purchase` value in their metadata are excluded from the free-image build.

2. The `build-free-template-images` matrix job builds **one Docker image per
   free template**, publishing to Docker Hub as
   `drupalforge/<template-name>:main`.

   It uses
   [`drupalforge/docker_publish_action`](https://github.com/drupalforge/docker_publish_action).

3. Each image is published with the tag pattern:

   ```
   drupalforge/<template-id>:main
   ```

   where `<template-id>` exactly matches a top-level key in `site-templates.yml`
   (e.g. `drupalforge/haven:main`, `drupalforge/convene:main`).

### Selecting the site template

The free- and paid-template jobs pass `DRUPAL_CMS_SITE_TEMPLATE` per matrix
entry through the reusable workflow's generic `init_env` secret. `SITE_NAME`
is set from the template's `name` metadata and used as the installed site's
name. If it is unset, `init.sh` defaults it to `Drupal CMS`. The generic
`drupal_cms` image continues to use the recipe-based base installation.

Paid templates are published to GHCR, where new packages are private by
default. The paid-template job passes `COMPOSER_AUTH` for private Composer
dependencies and supplies the selected template through the reusable workflow's
generic `init_env` secret.

### Deprecating per-template repository workflows

Image generation in separate site-template repositories
(e.g. `drupalforge/haven`, `drupalforge/convene`) should be **disabled** so
that `drupalforge/drupal_cms` remains the single publishing source. Set the
`docker-publish-template.yml` workflow in each template repository to disabled
or remove it once the centralized workflow is validated.
