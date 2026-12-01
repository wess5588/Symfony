<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261127195125 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE praticien ADD user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE praticien ADD CONSTRAINT FK_D9A27D3A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D9A27D3A76ED395 ON praticien (user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE praticien DROP FOREIGN KEY FK_D9A27D3A76ED395');
        $this->addSql('DROP INDEX UNIQ_D9A27D3A76ED395 ON praticien');
        $this->addSql('ALTER TABLE praticien DROP user_id');
    }
}
