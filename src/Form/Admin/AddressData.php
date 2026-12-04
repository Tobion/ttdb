<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Embeddable\Address;
use Symfony\Component\Validator\Constraints as Assert;

final class AddressData
{
    #[Assert\Length(max: 100)]
    public ?string $street = null;

    #[Assert\Length(max: 10)]
    public ?string $zip = null;

    #[Assert\Length(max: 60)]
    public ?string $city = null;

    public static function fromAddress(Address $address): self
    {
        $data = new self();
        $data->street = $address->street;
        $data->zip = $address->zip;
        $data->city = $address->city;

        return $data;
    }

    public function toAddress(): Address
    {
        return new Address($this->street, $this->zip, $this->city);
    }
}
