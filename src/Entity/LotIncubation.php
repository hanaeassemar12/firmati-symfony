<?php

namespace App\Entity;

use App\Repository\LotIncubationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LotIncubationRepository::class)]
class LotIncubation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $quantite_mise = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date_placement = null;

    #[ORM\ManyToOne(targetEntity: Fermee::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Fermee $fermee = null; 

    public function getId(): ?int 
    { 
        return $this->id; 
    }

    public function getQuantiteMise(): ?int 
    { 
        return $this->quantite_mise; 
    }

    public function setQuantiteMise(int $quantite_mise): static 
    { 
        $this->quantite_mise = $quantite_mise; 
        return $this; 
    }

    public function getDatePlacement(): ?\DateTimeImmutable 
    { 
        return $this->date_placement; 
    }

    public function setDatePlacement(\DateTimeImmutable $date_placement): static 
    { 
        $this->date_placement = $date_placement; 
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

    public function __toString(): string 
    { 
        return "Lot #" . $this->id . " (" . $this->quantite_mise . " oeufs)"; 
    }
}