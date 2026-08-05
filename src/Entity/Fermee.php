<?php

namespace App\Entity;

use App\Repository\FermeeRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FermeeRepository::class)]
class Fermee
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $nom = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column]
    private ?int $societe_id = 3; 

    #[ORM\Column(type: 'integer', options: ["default" => 0])]
    private ?int $nb_femelles = 0;

    #[ORM\Column(type: 'integer', options: ["default" => 0])]
    private ?int $nb_males = 0;

    public function getNbFemelles(): ?int 
    { 
        return $this->nb_femelles; 
    }
    public function setNbFemelles(int $nb_femelles): static 
    { 
        $this->nb_femelles = $nb_femelles; 
        return $this; 
    }
    public function getNbMales(): ?int 
    { 
        return $this->nb_males;
    }
    public function setNbMales(int $nb_males): static 
    { 
        $this->nb_males = $nb_males; 
        return $this; 
    }
    public function getId(): ?int 
    { 
        return $this->id; 
    }
    public function getNom(): ?string 
    { 
        return $this->nom; 
    }
    public function setNom(string $nom): static 
    { $this->nom = $nom; 
        return $this; 
    }
    public function getAdresse(): ?string 
    { 
        return $this->adresse; 
    }
    public function setAdresse(?string $adresse): static 
    { $this->adresse = $adresse; 
        return $this; 
    }
    public function getSocieteId(): ?int 
    { 
        return $this->societe_id; 
    }
    public function setSocieteId(int $societe_id): static 
    { 
        $this->societe_id = $societe_id; 
        return $this; 
    }

    public function __toString(): string 
    { 
        return $this->nom; 
    }
}