#!/usr/bin/env bash

: "${DRUPALFORGE_MAX_ATTEMPTS:=2}"

export PATH="$APP_ROOT/vendor/bin:$PATH"
if [ -n "${DEBUG_SCRIPT:-}" ]; then
  set -x
fi
set -eu -o pipefail
cd $APP_ROOT

export SITE_NAME="${SITE_NAME:-Drupal CMS}"

LOG_FILE="logs/init-$(date +%F-%T).log"
exec > >(tee $LOG_FILE) 2>&1

TIMEFORMAT=%lR
# Install regardless of security audit.
export COMPOSER_NO_AUDIT=1
export COMPOSER_NO_BLOCKING=1
# Keep deprecated var for compatibility with Composer versions where
# COMPOSER_NO_BLOCKING/--no-blocking is not supported yet.
export COMPOSER_NO_SECURITY_BLOCKING=1

#== Remove root-owned files.
echo
echo Remove root-owned files.
time sudo rm -rf lost+found

#== Composer install.
echo
if [ -f composer.json ]; then
  if composer show cweagans/composer-patches ^2 &> /dev/null; then
    echo 'Update patches.lock.json.'
    time composer prl
    echo
  fi
else
  echo 'Generate composer.json.'
  time source .devpanel/composer_setup.sh
  echo
fi
time composer -n install --no-progress

#== Create the private files directory.
if [ ! -d private ]; then
  echo
  echo 'Create the private files directory.'
  time mkdir -m 775 private
else
  sudo chmod 775 -R private
fi

#== Create the config sync directory.
if [ ! -d config/sync ]; then
  echo
  echo 'Create the config sync directory.'
  time mkdir -pm 775 config/sync
else
  sudo chmod 775 -R config
fi

#== Install Drupal.
echo
if [ -z "$(drush status --field=db-status)" ]; then
  if [ -n "${DRUPAL_CMS_SITE_TEMPLATE:-}" ]; then
    echo "Install Drupal with site template: $DRUPAL_CMS_SITE_TEMPLATE."
    attempts=0
    until time drush -n si drupal_cms_installer "installer_site_template_form.add_ons=$DRUPAL_CMS_SITE_TEMPLATE"; do
      attempts=$((attempts + 1))
      if ! [ "$DRUPALFORGE_MAX_ATTEMPTS" -eq 0 ] && ! [ "$attempts" -lt "$DRUPALFORGE_MAX_ATTEMPTS" ]; then
        echo "Site template installation did not complete after $attempts attempts." >&2
        exit 1
      fi
    done
  else
    echo 'Install Drupal base system.'
    attempts=0
    until [ "$(drush sget install_task 2> /dev/null)" = 'install_configure_form' ]; do
      if ! [ "$DRUPALFORGE_MAX_ATTEMPTS" -eq 0 ] && ! [ "$attempts" -lt "$DRUPALFORGE_MAX_ATTEMPTS" ]; then
        echo "Base installation did not complete after $attempts attempts." >&2
        exit 1
      fi
      attempts=$((attempts + 1))
      time .devpanel/install
    done
  fi

  echo
  echo 'Enable Automatic Updates.'
  time drush -n en automatic_updates
  drush -n cset --input-format=yaml package_manager.settings additional_trusted_composer_plugins '["cweagans/composer-patches","drupal/site_template_helper","symfony/runtime"]'
  drush -n cset --input-format=yaml package_manager.settings include_unknown_files_in_project_root '["assets","patches.json","patches.lock.json"]'
  drush -n cset --input-format=yaml automatic_updates.settings unattended '{"method":"console","level":"patch"}'
  time drush ev '\Drupal::moduleHandler()->invoke("automatic_updates", "modules_installed", [[], FALSE])'

  echo
  time drush cr
else
  echo 'Update database.'
  time drush -n updb
fi

#== Warm up caches.
echo
echo 'Run cron.'
time drush cron
echo
echo 'Populate caches.'
time drush cache:warm &> /dev/null || :

#== Fix ownership for strict permissions.
echo
echo 'Fix ownership for strict permissions.'
time sudo chmod 775 -R web/sites/default/files
time sudo chown -R ${APACHE_RUN_USER:=www-data} web/sites/default/files private config/sync

#== Finish measuring script time.
INIT_DURATION=$SECONDS
INIT_HOURS=$(($INIT_DURATION / 3600))
INIT_MINUTES=$(($INIT_DURATION % 3600 / 60))
INIT_SECONDS=$(($INIT_DURATION % 60))
printf "\nTotal elapsed time: %d:%02d:%02d\n" $INIT_HOURS $INIT_MINUTES $INIT_SECONDS
