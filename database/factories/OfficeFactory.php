<?php

namespace Database\Factories;

use App\Models\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Office>
 */
class OfficeFactory extends Factory
{
    protected $model = Office::class;

    public function definition(): array
    {
        $codes = range(10, 99);
        shuffle($codes);

        foreach ($codes as $code) {
            $cd = str_pad((string) $code, 2, '0', STR_PAD_LEFT);

            if (Office::query()->where('cd', $cd)->whereNull('deleted_at')->exists()) {
                continue;
            }

            $name = fake()->company().' Office';
            $address = fake()->streetAddress();

            return [
                'name_en' => $name,
                'name_mm' => $name,
                'name_zh' => $name,
                'address_en' => $address,
                'address_mm' => $address,
                'address_zh' => $address,
                'phone_num1' => fake()->phoneNumber(),
                'cd' => $cd,
            ];
        }

        throw new \RuntimeException('Unable to generate an office code: all codes are assigned.');
    }
}
