<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add optional service and practitioner links to appointments';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rendez_vous ADD service_id INT DEFAULT NULL, ADD praticien_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_RDV_SERVICE ON rendez_vous (service_id)');
        $this->addSql('CREATE INDEX IDX_RDV_PRATICIEN ON rendez_vous (praticien_id)');
        $this->addSql('ALTER TABLE rendez_vous ADD CONSTRAINT FK_RDV_SERVICE FOREIGN KEY (service_id) REFERENCES service (id)');
        $this->addSql('ALTER TABLE rendez_vous ADD CONSTRAINT FK_RDV_PRATICIEN FOREIGN KEY (praticien_id) REFERENCES praticien (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rendez_vous DROP FOREIGN KEY FK_RDV_SERVICE');
        $this->addSql('ALTER TABLE rendez_vous DROP FOREIGN KEY FK_RDV_PRATICIEN');
        $this->addSql('DROP INDEX IDX_RDV_SERVICE ON rendez_vous');
        $this->addSql('DROP INDEX IDX_RDV_PRATICIEN ON rendez_vous');
        $this->addSql('ALTER TABLE rendez_vous DROP service_id, DROP praticien_id');
    }
}
