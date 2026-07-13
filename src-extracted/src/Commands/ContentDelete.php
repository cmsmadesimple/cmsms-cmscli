<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class ContentDelete extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'content-delete');
        $this->setDescription('Delete a content page');
        $this->addOperand(new Operand('page', Operand::REQUIRED));
        $this->addOption(Option::Create('f', 'force')
            ->setDescription('Force deletion without checking for children'));
    }

    public function handle()
    {
        $db = $this->getDb();
        $page = $this->getOperand('page')->getValue();
        $force = $this->getOption('force')->getValue();

        // Resolve page
        if (is_numeric($page)) {
            $content_id = (int)$page;
        } else {
            $content_id = $db->GetOne(
                'SELECT content_id FROM ' . CMS_DB_PREFIX . 'content WHERE content_alias = ?',
                [$page]
            );
        }
        if (!$content_id) throw new \RuntimeException("Page '$page' not found");

        // Check if it's the default page
        $default_id = $db->GetOne(
            'SELECT content_id FROM ' . CMS_DB_PREFIX . 'content WHERE default_content = 1'
        );
        if ($content_id == $default_id) {
            throw new \RuntimeException("Cannot delete the default page");
        }

        // Check for children
        if (!$force) {
            $children = $db->GetOne(
                'SELECT COUNT(*) FROM ' . CMS_DB_PREFIX . 'content WHERE parent_id = ?',
                [$content_id]
            );
            if ($children > 0) {
                throw new \RuntimeException("Page has $children child page(s). Use --force to delete anyway.");
            }
        }

        // Get alias for output
        $alias = $db->GetOne(
            'SELECT content_alias FROM ' . CMS_DB_PREFIX . 'content WHERE content_id = ?',
            [$content_id]
        );

        // Load and delete
        $contentops = \ContentOperations::get_instance();
        $obj = $contentops->LoadContentFromId($content_id, false);
        if (!$obj) throw new \RuntimeException("Failed to load page '$page'");

        $obj->Delete();

        // Update hierarchy
        $contentops->SetAllHierarchyPositions();

        echo "Deleted page '$alias' (ID: $content_id)\n";
    }
}
