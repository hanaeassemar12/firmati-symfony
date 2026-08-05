<?php

namespace App\Entity;

use App\Repository\MortaliteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MortaliteRepository::class)]
class Mortalite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column]
    private ?int $nb_morts_femelles = 0;

    #[ORM\Column]
    private ?int $nb_morts_males = 0;

    #[ORM\ManyToOne(targetEntity: Fermee::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Fermee $ferme = null;

    public function getId(): ?int 
    { 
        return $this->id; 
    }
    public function getDate(): ?\DateTimeInterface 
    { 
        return $this->date; 
    }
    public function setDate(\DateTimeInterface $date): static 
    { 
        $this->date = $date; 
        return $this; 
    }
    public function getNbMortsFemelles(): ?int 
    { 
        return $this->nb_morts_femelles; 
    }
    public function setNbMortsFemelles(int $nb_morts_femelles): static 
    { 
        $this->nb_morts_femelles = $nb_morts_femelles; 
        return $this; 
    }
    public function getNbMortsMales(): ?int 
    { 
        return $this->nb_morts_males; 
    }
    public function setNbMortsMales(int $nb_morts_males): static 
    { 
        $this->nb_morts_males = $nb_morts_males; 
        return $this; 
    }
    public function getFermee(): ?Fermee 
    { 
        return $this->fermee; 
    }
    public function setFermee(?Fermee $ferme): static 
    { 
        $this->fermee = $ferme; 
        return $this; 
    }
}