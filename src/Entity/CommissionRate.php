<?php

namespace App\Entity;

use App\Repository\CommissionRateRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CommissionRateRepository::class)]
#[ORM\Table(name: 'commission_rate')]
class CommissionRate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    private string $marketplace = '';

    #[ORM\Column(length: 120)]
    private string $category = '';

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2)]
    private string $percent = '0.00';

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $percentMax = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMarketplace(): string
    {
        return $this->marketplace;
    }

    public function setMarketplace(string $marketplace): self
    {
        $this->marketplace = $marketplace;

        return $this;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function setCategory(string $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getPercent(): string
    {
        return $this->percent;
    }

    public function setPercent(string $percent): self
    {
        $this->percent = $percent;

        return $this;
    }

    public function getPercentMax(): ?string
    {
        return $this->percentMax;
    }

    public function setPercentMax(?string $percentMax): self
    {
        $this->percentMax = $percentMax;

        return $this;
    }
}
