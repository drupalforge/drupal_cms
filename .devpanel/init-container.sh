#!/bin/bash
# ---------------------------------------------------------------------
# Copyright (C) 2026 DevPanel
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU Affero General Public License as
# published by the Free Software Foundation version 3 of the
# License.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU Affero General Public License for more details.
#
# For GNU Affero General Public License see <https://www.gnu.org/licenses/>.
# ----------------------------------------------------------------------

: "${DRUPALFORGE_MAX_ATTEMPTS:=2}"

export PATH="$APP_ROOT/vendor/bin:$PATH"
cd $APP_ROOT

#== Import database
if [ -z "$(drush status --field=db-status)" ]; then
  if [[ -f .devpanel/dumps/db.sql.gz ]]; then
    echo 'Import mysql file ...'
    drush sqlq --file=../.devpanel/dumps/db.sql.gz
    gzip .devpanel/dumps/db.sql
  fi

  # We apply the AI recipe here to give every container its own key.
  echo
  echo 'Apply drupal_cms_ai recipe.'
  if [ "$(drush sget install_task 2> /dev/null)" = 'done' ]; then
    recipe_command=(-q recipe)
  else
    recipe_command=(--include=.devpanel/drush -q drupalforge:recipe)
  fi
  attempts=0
  until drush "${recipe_command[@]}" ../recipes/drupal_cms_ai -i drupal_cms_ai.provider=amazeeai; do
    attempts=$((attempts + 1))
    if ! [ "$DRUPALFORGE_MAX_ATTEMPTS" -eq 0 ] && ! [ "$attempts" -lt "$DRUPALFORGE_MAX_ATTEMPTS" ]; then
      echo "AI recipe application did not complete after $attempts attempts." >&2
      exit 1
    fi
  done
  drush -n cset klaro.klaro_app.deepchat status 0
fi

if [[ -n "${DB_SYNC_VOL:-}" ]]; then
  if [[ ! -f "../build/.devpanel/init-container.sh" ]]; then
    sudo rm -rf ../build/lost+found
    php web/modules/contrib/automatic_updates/auto-update
    echo 'Sync volume...'
    if [[ -n "${DRUPALFORGE_DEVCONTAINER:-}" ]]; then
      # Preserve source permissions, but ensure rsync-created directories remain
      # user-writable so it can continue copying nested files on fresh volumes.
      sudo rsync -a --chmod=Du+w --ignore-existing --exclude .git --exclude .devpanel/dumps ./ ../build
    else
      sudo rsync -a --delete --ignore-existing --exclude .devpanel/dumps ./ ../build
      git -C ../build fetch --unshallow
    fi
  fi

  #== Fix ownership for strict permissions.
  echo
  echo 'Fix ownership for strict permissions.'
  sudo chown -R ${APACHE_RUN_USER:=www-data}:${APACHE_RUN_GROUP:=www-data} ../build/web/sites/default/files ../build/private ../build/config/sync
fi

echo 'Run cron.'
drush cron
echo
echo 'Populate caches.'
drush cache:warm &> /dev/null || :
if [ "$(drush sget install_task 2> /dev/null)" = 'done' ]; then
  .devpanel/warm
  .devpanel/warm /user/login
fi
