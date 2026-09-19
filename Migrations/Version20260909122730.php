<?php

declare(strict_types=1);

namespace Formalms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260909122730 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace core menu icons with Lucide icons';
    }

    public function up(Schema $schema): void
    {
        $icons = [
            '_DASHBOARD' => 'layout-dashboard',
            '_MYCOURSES' => 'book-open',
            '_CATALOGUE' => 'library',
            '_PUBLIC_FORUM' => 'messages-square',
            '_KNOWLEDGE_REPO' => 'database',
            '_HELPDESK' => 'circle-help',
            '_KNOWLEDGE_ASSISTANT' => 'bot-message-square',
            '_TANGERINE_GAMIFICATION' => 'trophy',
            '_COURSEPATH' => 'book-open',
            '_TANGERINELIVE' => 'video',
            '_VIDEOCONFERENCE' => 'video',
            '_COURSE_RECOMMENDATION' => 'sparkles',
            '_USER_MANAGMENT' => 'users',
            '_FIRST_LINE_lms' => 'library',
            '_CONTENTS' => 'file-text',
            '_REPORT' => 'chart-no-axes-column',
            '_CONFIGURATION' => 'settings',
            '_SUPPORT_DESK' => 'headset',
            '_AI_CHATBOT' => 'bot',
        ];

        foreach ($icons as $name => $icon) {
            $this->addSql(
                'UPDATE core_menu SET image = ? WHERE name = ?',
                [
                    sprintf('<i data-lucide="%s"></i>', $icon),
                    $name,
                ]
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Intentionally left empty.
        // The previous icon values may differ between installations,
        // so restoring hard-coded legacy icons could overwrite custom values.
    }

}