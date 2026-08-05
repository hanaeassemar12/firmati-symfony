<?php

namespace App\Entity;

use App\Repository\RamassageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RamassageRepository::class)]
class Ramassage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $quantite = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date_ramassage = null;

    #[ORM\ManyToOne(targetEntity: Fermee::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Fermee $fermee = null;

    #[ORM\ManyToOne(targetEntity: TypeOeuf::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?TypeOeuf $type_oeuf = null;

    public function getId(): ?int 
    { 
        return $this->id; 
    }
    public function getQuantite(): ?int 
    { 
        return $this->quantite; 
    }
    public function setQuantite(int $quantite): static 
    { 
        $this->quantite = $quantite; 
        return $this; 
    }
    public function getDateRamassage(): ?\DateTimeImmutable 
    { 
        return $this->date_ramassage; 
    }
    public function setDateRamassage(\DateTimeImmutable $date_ramassage): static 
    { 
        $this->date_ramassage = $date_ramassage; 
        return $this; 
    }
    public function getFermee(): ?Fermee
    { 
        return $this->fermee; 
    }

    public function setFermee(?Fermee $fermee): static
    { 
        $this->fermee = $fermee; 
        return $this; 
    }
    public function getTypeOeuf(): ?TypeOeuf 
    { 
        return $this->type_oeuf; 
    }
    public function setTypeOeuf(?TypeOeuf $type_oeuf): static 
    { 
        $this->type_oeuf = $type_oeuf; 
        return $this; 
    }
}