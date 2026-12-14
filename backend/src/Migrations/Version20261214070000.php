<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create tickets and ticket_comments tables for Helpdesk sample module';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE tickets (id UUID NOT NULL, ticket_number VARCHAR(24) NOT NULL, subject VARCHAR(180) NOT NULL, description TEXT NOT NULL, status VARCHAR(24) NOT NULL, priority VARCHAR(24) NOT NULL, category VARCHAR(60) NOT NULL, sla_due_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, resolved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, requester_id UUID NOT NULL, assignee_id UUID DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_54469DF4ECD2759F ON tickets (ticket_number)');
        $this->addSql('CREATE INDEX idx_tickets_requester_id ON tickets (requester_id)');
        $this->addSql('CREATE INDEX idx_tickets_status_priority ON tickets (status, priority)');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT FK_54469DF4ED442CF4 FOREIGN KEY (requester_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT FK_54469DF459EC7D60 FOREIGN KEY (assignee_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');

        $this->addSql('CREATE TABLE ticket_comments (id UUID NOT NULL, body TEXT NOT NULL, is_internal BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ticket_id UUID NOT NULL, author_id UUID NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_ticket_comments_ticket_id ON ticket_comments (ticket_id)');
        $this->addSql('ALTER TABLE ticket_comments ADD CONSTRAINT FK_DAF76AAB700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE ticket_comments ADD CONSTRAINT FK_DAF76AABF675F31B FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ticket_comments DROP CONSTRAINT FK_DAF76AAB700047D2');
        $this->addSql('ALTER TABLE ticket_comments DROP CONSTRAINT FK_DAF76AABF675F31B');
        $this->addSql('DROP TABLE ticket_comments');
        $this->addSql('ALTER TABLE tickets DROP CONSTRAINT FK_54469DF4ED442CF4');
        $this->addSql('ALTER TABLE tickets DROP CONSTRAINT FK_54469DF459EC7D60');
        $this->addSql('DROP TABLE tickets');
    }
}
