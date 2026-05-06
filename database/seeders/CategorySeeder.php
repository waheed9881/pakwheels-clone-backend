<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $tree = [
            [
                'name' => 'Used Cars',
                'name_bn' => 'ব্যবহৃত গাড়ি',
                'listing_type' => 'used_car',
                'children' => [
                    'Sedan',
                    'Hatchback',
                    'SUV',
                    'Crossover',
                    'Pickup',
                    'Van',
                    'Wagon',
                    'Hybrid Cars',
                    'Electric Cars',
                ],
            ],
            [
                'name' => 'New Cars',
                'name_bn' => 'নতুন গাড়ি',
                'listing_type' => 'new_car',
                'children' => [
                    'Brand New Sedan',
                    'Brand New SUV',
                    'Brand New Hatchback',
                    'Upcoming Cars',
                ],
            ],
            [
                'name' => 'Used Bikes',
                'name_bn' => 'ব্যবহৃত বাইক',
                'listing_type' => 'used_bike',
                'children' => [
                    'Standard Bikes',
                    'Sports Bikes',
                    'Scooters',
                    'Touring Bikes',
                    'Electric Bikes',
                ],
            ],
            [
                'name' => 'New Bikes',
                'name_bn' => 'নতুন বাইক',
                'listing_type' => 'new_bike',
                'children' => [
                    'Brand New Bikes',
                    'Upcoming Bikes',
                ],
            ],
            [
                'name' => 'Auto Parts',
                'name_bn' => 'অটো পার্টস',
                'listing_type' => 'auto_part',
                'children' => [
                    'Engine Parts',
                    'Body Parts',
                    'Wheels & Tyres',
                    'Lights & Lamps',
                    'Interior Parts',
                    'Electronics',
                    'Accessories',
                    'Oil & Fluids',
                ],
            ],
            [
                'name' => 'Tyres & Rims',
                'name_bn' => 'টায়ার ও রিম',
                'listing_type' => 'tyre_rim',
                'children' => [
                    'Car Tyres',
                    'Bike Tyres',
                    'Alloy Rims',
                    'Steel Rims',
                ],
            ],
            [
                'name' => 'Accessories',
                'name_bn' => 'অ্যাক্সেসরিজ',
                'listing_type' => 'accessory',
                'children' => [
                    'Car Accessories',
                    'Bike Accessories',
                    'Interior Accessories',
                    'Exterior Accessories',
                ],
            ],
            [
                'name' => 'Services',
                'name_bn' => 'সার্ভিসেস',
                'listing_type' => 'service',
                'children' => [
                    'Car Services',
                    'Bike Services',
                    'Inspection Services',
                    'Insurance Services',
                    'Finance Services',
                ],
            ],
        ];

        $sort = 1;
        foreach ($tree as $parentData) {
            $parentSlug = Str::slug($parentData['name']);

            $parent = Category::query()->updateOrCreate(
                ['slug' => $parentSlug],
                [
                    'parent_id' => null,
                    'name' => $parentData['name'],
                    'name_bn' => $parentData['name_bn'],
                    'listing_type' => $parentData['listing_type'],
                    'sort_order' => $sort++,
                    'is_active' => true,
                ],
            );

            foreach ($parentData['children'] as $index => $childName) {
                Category::query()->updateOrCreate(
                    ['slug' => Str::slug($parentData['name'].' '.$childName)],
                    [
                        'parent_id' => $parent->id,
                        'name' => $childName,
                        'name_bn' => null,
                        'listing_type' => $parentData['listing_type'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
