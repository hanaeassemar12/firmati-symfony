<?php

namespace App\Entity;

use App\Repository\EclosionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EclosionRepository::class)]
class Eclosion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $poussins_reussis = null;
    #[ORM\Column]
    private ?int $oeufs_clairs = null;

    #[ORM\Column]
    private ?int $morts_embryonnaires = null;
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date_eclosion = null;

    #[ORM\OneToOne(targetEntity: LotIncubation::class, cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(nullable: false)]
    private ?LotIncubation $lot_incubation = null;

    public function getId(): ?int 
    { 
        return $this->id; 
    }
    public function getPoussinsReussis(): ?int 
    { 
        return $this->poussins_reussis; 
    }
    public function setPoussinsReussis(int $poussins_reussis): static 
    { 
        $this->poussins_reussis = $poussins_reussis; 
            return $this; 
    }
    public function getOeufsClairs(): ?int 
    {
         return $this->oeufs_clairs; 
    }
    public function setOeufsClairs(int $oeufs_clairs): static 
    { 
        $this->oeufs_clairs = $oeufs_clairs; 
        return $this; 
    }
    public function getMortsEmbryonnaires(): ?int 
    {
         return $this->morts_embryonnaires; 
    }
    public function setMortsEmbryonnaires(int $morts_embryonnaires): static 
    { 
        $this->morts_embryonnaires = $morts_embryonnaires; 
        return $this; 
    }
    public function getDateEclosion(): ?\DateTimeImmutable 
    { 
        return $this->date_eclosion; 
    }
    public function setDateEclosion(\DateTimeImmutable $date_eclosion): static 
    {
         $this->date_eclosion = $date_eclosion; 
         return $this; 
    }
    public function getLotIncubation(): ?LotIncubation 
    { 
        return $this->lot_incubation; 
    }
    public function setLotIncubation(LotIncubation $lot_incubation): static 
    { $this->lot_incubation = $lot_incubation; 
        return $this; 
    }
}