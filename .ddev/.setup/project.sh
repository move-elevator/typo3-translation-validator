# Repo-owned customizations for `ddev install`, sourced by the DDEV add-on.

# The Composer plugin of composer-translation-validator would otherwise abort the sandbox install.
COMPOSER_CONFIG=(
    'allow-plugins.move-elevator/composer-translation-validator true'
)

# Make the fixture extensions loadable, so `ddev 14 typo3 translations:validate translation_test` works.
ADDITIONAL_PACKAGES=(
    'test/translation-test:*@dev'
    'test/translation-consumer:*@dev'
)
