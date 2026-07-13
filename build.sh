#!/bin/bash
# Build cmscli.phar
# Run from WSL: bash build.sh

cd /mnt/f/cmsms.com/public_html/modules/cmscli/src-extracted

php -d phar.readonly=0 /home/pixelsolutions/.config/composer/vendor/bin/box compile

cp cmscli.phar /mnt/f/cmsms.com/public_html/modules/cmscli/cmscli.phar

echo "Built: /mnt/f/cmsms.com/public_html/modules/cmscli/cmscli.phar"
php cmscli.phar --version
