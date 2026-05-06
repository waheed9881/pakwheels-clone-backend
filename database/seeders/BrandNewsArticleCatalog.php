<?php

namespace Database\Seeders;

/**
 * Structured blog seed data (Bangladesh marketplace). HTML is built with escaped text — safe for {@see e()}.
 */
final class BrandNewsArticleCatalog
{
    /**
     * @return list<array{slug:string,title:string,excerpt:string,cover:string,sections:array<string, list<string|array{type:string, items:list<string>}>}>}
     */
    public static function articles(): array
    {
        $covers = [
            'https://images.unsplash.com/photo-1593941707882-a5bba14938c7?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1471443671018-995b436dd949?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1549317661-e5852d584be7?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1519641471654-76ce0107ad1b?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1489824904134-891ab64532f1?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1449965408869-eaa3f722e40d?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1503376780353-7e35806629aa?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1533473354931-3bcc7d43b292?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1559416523-140ddc3d238c?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1560179707-f14e90ef3623?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1619642751034-765dfdf7c58e?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1493238792000-8113da705763?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1511910840099-fc197a575e4e?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1555215695-3004980ad54e?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1487754180451-c456f7a11a52?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1544636331-e26879cd4d9b?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1502877338535-766e1452684a?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=1400&q=80',
            'https://images.unsplash.com/photo-1494976388531-dcad889b5fc9?auto=format&fit=crop&w=1400&q=80',
        ];

        $specs = [
            [
                'slug' => 'bd-ev-buying-checklist-2026',
                'title' => 'EV buying checklist for Bangladesh in 2026',
                'excerpt' => 'Charging access, warranty transfer, and realistic range before you put money down on an electric car in Dhaka or Chattogram.',
                'sections' => [
                    'Start with where you will charge' => [
                        'Most Bangladeshi buyers do not have a private garage with a wall box. Map apartment parking rules, shared load limits, and whether your building allows outdoor cabling before you fall in love with a specific model.',
                        'If you rely on public or workplace charging, check real opening hours and connector types. A car that only fast-charges on a network you cannot reach in your weekly routine will feel like the wrong purchase within a month.',
                        ['type' => 'ul', 'items' => [
                            'Confirm overnight charging plan (home, office, or paid hub).',
                            'Ask the seller for battery state-of-health data if the OEM app supports it.',
                            'Verify service coverage for high-voltage components in your city.',
                        ]],
                    ],
                    'Warranty, import paperwork, and resale' => [
                        'Parallel imports may bundle different warranty terms than official channel cars. Read what transfers to the next owner and whether the battery warranty is mileage-capped.',
                        'Strong documentation (invoice, customs release, registration) protects resale. Keep a folder of every software update receipt and dealer visit — EV buyers ask sharper questions than average used-car shoppers.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-hybrid-demand-fuel-prices',
                'title' => 'Why hybrid listings are climbing as fuel prices move',
                'excerpt' => 'Metro buyers are comparing hybrid sedans and compact SUVs more closely—here is what inventory trends suggest.',
                'sections' => [
                    'What changed in buyer behaviour' => [
                        'When pump prices spike, marketplace filters for hybrid and efficient petrol powertrains see more traffic. Sellers who tag fuel type accurately and show real fuel logs get faster replies.',
                        'Hybrids are not magic — brake service, transmission fluid intervals, and hybrid battery cooling paths still need attention on older imports.',
                    ],
                    'How to compare total cost, not sticker price' => [
                        'Build a simple spreadsheet: purchase price, insurance bracket, expected service for 20,000 km, and realistic fuel litres per month on your commute.',
                        ['type' => 'ul', 'items' => [
                            'Prefer listings with recent hybrid battery health scan if available.',
                            'Listen for inverter whine on slow manoeuvres during a test drive.',
                            'Cross-check tyre size — odd sizes cost more locally.',
                        ]],
                    ],
                ],
            ],
            [
                'slug' => 'bd-suv-comparison-cr-v-harrier',
                'title' => 'Honda CR-V vs Toyota Harrier: which SUV fits Bangladesh buyers?',
                'excerpt' => 'Two popular premium-SUV lanes—space, ride height, and running costs in Dhaka traffic.',
                'sections' => [
                    'Daily driving in Dhaka and highway trips' => [
                        'Both SUVs offer commanding seating positions that help in waterlogged streets and tight visibility at intersections. Harrier often leans toward a coupe-like roofline; CR-V prioritises upright rear headroom.',
                        'If you carry elderly parents or tall teenagers weekly, sit in the second row yourself with the front seats adjusted to your driving position. Measure boot depth with your typical luggage.',
                    ],
                    'Running costs and parts' => [
                        'Check local parts pricing for consumables you will replace often — wipers, brakes, suspension bushings on broken roads.',
                        ['type' => 'ul', 'items' => [
                            'CR-V: familiar service ecosystem for long-time Honda owners.',
                            'Harrier: confirm headlamp and radar-sensor calibration costs if equipped.',
                            'Either: insist on documented timing chain / belt history where applicable.',
                        ]],
                    ],
                ],
            ],
            [
                'slug' => 'bd-suv-under-50-lakh-shortlist',
                'title' => 'SUV shortlist under fifty lakh taka: what to verify first',
                'excerpt' => 'Budget bands move with duty and yen—use this as a sanity checklist before you message sellers.',
                'sections' => [
                    'Paperwork before negotiation' => [
                        'Ask for auction sheet photos, chassis number, and a walk-around cold start video. Mismatched panels are not always a deal-breaker if disclosed — surprises after deposit are.',
                        'Budget bands shift with exchange rates and duty policy. Treat online “average prices” as a compass, not a contract.',
                    ],
                    'Mechanical priorities on used SUVs' => [
                        'Raise the car if you can: look at subframe rust, leaking shocks, and CV boot condition. Bangladesh road camber accelerates wear on heavy SUVs.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-jdm-auction-sheet-basics',
                'title' => 'JDM auction sheet basics for first-time Bangladesh buyers',
                'excerpt' => 'Grades, notes, and common mistranslations that trip up new importers.',
                'sections' => [
                    'Reading grades and comments' => [
                        'Auction grades summarise cosmetic and, sometimes, structural notes at the time of auction — not a promise at delivery. Learn the auction house legend instead of guessing from Google Translate screenshots.',
                        'Interior grades (tobacco smell, seat wear) often matter more to families than a tiny wing dent.',
                    ],
                    'Red lines worth walking away from' => [
                        ['type' => 'ul', 'items' => [
                            'Major structural notes without transparent repair documentation.',
                            'Odometer inconsistency vs wear patterns.',
                            'Missing export certificate or inconsistent chassis stamping.',
                        ]],
                    ],
                ],
            ],
            [
                'slug' => 'bd-recon-duty-registration-overview',
                'title' => 'Reconditioned cars: duty, CC brackets, and registration paperwork',
                'excerpt' => 'A plain-language map of the costs buyers often forget when comparing port cities.',
                'sections' => [
                    'Beyond the C and F invoice' => [
                        'Registration, fitness, number plates, and insurance stack on top of landed cost. If you finance, bank processing fees and valuation surveys also bite.',
                        'Port choice can change logistics timelines — factor rent-a-car or ride-hail costs while you wait for clearance.',
                    ],
                    'Who to trust for numbers' => [
                        'Use a licensed clearing agent for duty brackets — blog posts go out of date the day policy changes.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-mileage-tampering-red-flags',
                'title' => 'Mileage tampering: red flags on used Japanese imports',
                'excerpt' => 'Pedal wear, service stamps, and tyre age should tell the same story as the odometer.',
                'sections' => [
                    'Interior tells the truth first' => [
                        'Shiny steering wheel leather, collapsed seat bolsters, and worn pedal rubber rarely match 25,000 km claims. Compare with tyre manufacturing dates and brake disc lips.',
                    ],
                    'Documentation beats gut feel' => [
                        ['type' => 'ul', 'items' => [
                            'Ask for periodic inspection (shaken) history photos if available.',
                            'Look for consistent dealer stamps in the service booklet.',
                            'Match auction odometer snapshot to export paperwork timeline.',
                        ]],
                    ],
                ],
            ],
            [
                'slug' => 'bd-toyota-noah-family-mpv-guide',
                'title' => 'Toyota Noah in Bangladesh: family MPV buying guide',
                'excerpt' => 'Sliding doors, seating flexibility, and resale patterns for school-run vans.',
                'sections' => [
                    'Power sliding doors and school traffic' => [
                        'Noah shines when both sides need kerb access in narrow lanes. Test each door motor under load — weak motors chatter when tracks are dry or bent.',
                        'Rear AC vents matter in April heat; confirm blower speeds on row three if you use it weekly.',
                    ],
                    'Resale and buyer pool' => [
                        'Neutral colours and smoke-free interiors sell faster. Keep service receipts for power-door regulators — buyers ask.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-hilux-commercial-buyer-notes',
                'title' => 'Toyota Hilux for business: payload, finance, and resale',
                'excerpt' => 'Fleet buyers and small businesses weigh diesel maintenance against contract work cycles.',
                'sections' => [
                    'Commercial use checklist' => [
                        'Inspect load bed ribs, tailgate hinges, and rear bumper hits from jobsite reversing. 4WD service history matters if the truck worked launch ramps or riverbeds.',
                    ],
                    'Finance and depreciation' => [
                        'Banks treat commercial vehicles differently from private saloons — compare tenure, balloon options, and insurance bundles before you sign.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-bank-loan-vs-cash-used-car',
                'title' => 'Bank loan vs cash for a used car in Bangladesh',
                'excerpt' => 'When financing makes sense, and when it hides a bad deal behind low monthly payments.',
                'sections' => [
                    'APR vs sticker discount' => [
                        'A low EMI can mask a high effective rate or forced insurance products. Model total outflow over the full tenure, including early settlement penalties if you plan to prepay.',
                    ],
                    'Cash advantages and risks' => [
                        'Cash can win sharp listings, but never skip a written agreement and chassis verification. Escrow through a bank or lawyer is still wise for first-time private deals.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-chattogram-vs-dhaka-sourcing',
                'title' => 'Dhaka vs Chattogram: sourcing and inspecting inventory',
                'excerpt' => 'Port proximity, traffic patterns, and how serious buyers schedule inspections.',
                'sections' => [
                    'Where inventory differs' => [
                        'Chattogram sometimes sees fresher import batches for certain trims; Dhaka offers density and faster comparison shopping. Neither is “better” — match the city to your calendar and transport budget.',
                    ],
                    'Inspection logistics' => [
                        ['type' => 'ul', 'items' => [
                            'Book a lift slot before you travel.',
                            'Bring OBD scanner if you trust your own codes list.',
                            'Photograph underside yourself — do not rely only on seller clips.',
                        ]],
                    ],
                ],
            ],
            [
                'slug' => 'bd-insurance-first-time-owners',
                'title' => 'Car insurance tips for first-time owners in Bangladesh',
                'excerpt' => 'Comprehensive vs third-party, add-ons that matter in flood-prone months, and claim hygiene.',
                'sections' => [
                    'Read exclusions before monsoon' => [
                        'Engine hydrolock and glass riders vary by insurer. If you park in flood-prone basements, ask explicitly how claims are handled.',
                    ],
                    'Claims hygiene' => [
                        'Declare accessories that affect value — audio, rims, LPG/CNG kits. Photos at policy inception reduce disputes later.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-cng-conversion-resale',
                'title' => 'CNG conversion and resale: what marketplace buyers notice',
                'excerpt' => 'Cylinder certification, boot space, and how conversions change buyer pools.',
                'sections' => [
                    'Paperwork wins' => [
                        'RTO-friendly installation with serial-visible cylinder and valid retest dates sells faster than “clean install, trust me” listings.',
                    ],
                    'Buyer segments' => [
                        'Premium sport trims may lose enthusiasts after CNG; family commuters may value running cost more. Price accordingly and disclose honestly in the ad text.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-compact-mpv-brv-xpander',
                'title' => 'Honda BR-V vs Mitsubishi Xpander for growing families',
                'excerpt' => 'Third-row reality checks, ground clearance on rural roads, and maintenance networks.',
                'sections' => [
                    'Third row is for humans, not myths' => [
                        'Fold row three, sit in row two, then try row three with adults in front. Measure your child seat depth — some anchors sit awkwardly on MPV floors.',
                    ],
                    'Ground clearance and trips' => [
                        'If you visit village roads monthly, scrape angles and sump height matter more than brochure ride height. Bring a tape measure and compare to your current car.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-allion-premio-value-retention',
                'title' => 'Toyota Allion vs Premio: which holds value in Bangladesh?',
                'excerpt' => 'Similar underpinnings, different buyer perception—how trim and colour move days-on-market.',
                'sections' => [
                    'What actually moves resale' => [
                        'Yen shifts and grade letters swing prices faster than minor spec differences. Full auction documentation and consistent service history beat a single “rare colour” gimmick.',
                    ],
                    'Neutral maintenance story' => [
                        ['type' => 'ul', 'items' => [
                            'Silver and white still exit faster in most districts.',
                            'Smoker or pet interiors discount harder than small dents.',
                            'Matching tyres dated within three years reassure buyers.',
                        ]],
                    ],
                ],
            ],
            [
                'slug' => 'bd-pre-purchase-inspection-dhaka',
                'title' => 'Pre-purchase inspection checklist for Dhaka buyers',
                'excerpt' => 'A one-page flow: underside, electronics, and a short test route that surfaces hidden issues.',
                'sections' => [
                    'Under the car in ten minutes' => [
                        'Look for fresh undercoat hiding welds, oil weeps at turbo lines, and torn CV boots. Corrosion at rear arch lips is common on cars that lived near the coast.',
                    ],
                    'Electronics and AC' => [
                        'Scan every window switch, mirror fold, and rear defogger. Run AC on recirc for ten minutes — weak compressors show up as lukewarm ducts in idle traffic.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-fielder-axio-used-market',
                'title' => 'Toyota Fielder vs Axio in the used Bangladesh market',
                'excerpt' => 'Wagon practicality against sedan simplicity—what commuters actually pay for.',
                'sections' => [
                    'Boot volume vs parking stress' => [
                        'Fielder wins airport runs and equipment hauls. Axio can be easier in tight Uttara lane parking. Test your building ramp turning circle with each body style.',
                    ],
                    'Fleet history clues' => [
                        'Uniform seat wear, radio delete, and rubber mats often hint at ride-share past — not automatically bad, but price should reflect higher interior cycles.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-fog-season-lighting-safety',
                'title' => 'Fog season driving: lights, tyres, and spacing on highways',
                'excerpt' => 'Simple upgrades that reduce risk on long highway runs when visibility drops.',
                'sections' => [
                    'Legal lighting beats purple pods' => [
                        'Correct beam pattern and aim matter more than colour temperature. Mis-aimed LEDs blind oncoming traffic and still leave you guessing edge lines in real fog.',
                    ],
                    'Tyres and following distance' => [
                        'Half-worn tyres hydroplane earlier than you expect on BR-7 dew mornings. Double following distance in convoy traffic — tailgating is not a personality trait, it is a physics failure.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-rav4-used-buyers-guide',
                'title' => 'Toyota RAV4 used buyers guide for Bangladesh',
                'excerpt' => 'Hybrid vs petrol trims, ground clearance, and what to check on higher-mileage units.',
                'sections' => [
                    'Hybrid specifics' => [
                        'Listen for brake blending groan at parking speeds. Check inverter recall applicability by VIN through official channels — do not trust forum screenshots alone.',
                    ],
                    'Petrol trims' => [
                        'Higher ride height helps monsoon crossings but watch rear hatch alignment after minor shunts — water ingress stains headliners slowly.',
                    ],
                ],
            ],
            [
                'slug' => 'bd-yaris-cross-city-suv',
                'title' => 'Toyota Yaris Cross: city SUV notes for Bangladeshi traffic',
                'excerpt' => 'Compact footprint, tight U-turns, and parking in older neighbourhoods.',
                'sections' => [
                    'City-first buyers' => [
                        'If most kilometres are school runs and Gulshan meetings, compare real tank range in stop-start traffic, not best-case highway loops.',
                    ],
                    'Parking and mirrors' => [
                        ['type' => 'ul', 'items' => [
                            'Measure your apartment slot width including mirror fold.',
                            'Check 360 camera latency at night if equipped.',
                            'Compare insurance group to your previous hatch.',
                        ]],
                    ],
                ],
            ],
            [
                'slug' => 'bd-land-cruiser-prado-ownership',
                'title' => 'Land Cruiser Prado: ownership costs serious buyers should model',
                'excerpt' => 'Tyres, suspension, and highway stability—why Prado holds a premium lane.',
                'sections' => [
                    'Tyres and suspension are the silent budget' => [
                        'Four matching quality tyres matter more on a heavy ladder-frame SUV than on a city hatch. Budget bushings and alignments after pothole season — skipping them eats tyres faster.',
                    ],
                    'Long-term value' => [
                        'Transparent dealer or specialist service history keeps resale strong. Buyers pay for documented KDSS or air suspension maintenance, not mystery garage receipts.',
                    ],
                ],
            ],
        ];

        $out = [];
        foreach ($specs as $i => $row) {
            $body = self::htmlFromSections($row['sections']);
            if ($row['slug'] === 'bd-ev-buying-checklist-2026') {
                $inline = 'https://images.unsplash.com/photo-1563013545-024ae48e48df?auto=format&fit=crop&w=1200&q=80';
                $body .= '<figure class="my-10"><img src="'.e($inline).'" alt="" width="1200" height="675" class="h-64 w-full rounded-xl object-cover shadow-md md:h-80" loading="lazy" decoding="async" /><figcaption class="mt-2 text-sm text-slate-600">'.e('Plan charge access before you fall in love with a specific model — brochure range is only half the story.').'</figcaption></figure>';
            }

            $out[] = [
                'slug' => $row['slug'],
                'title' => $row['title'],
                'excerpt' => $row['excerpt'],
                'cover' => $covers[$i % count($covers)],
                'body' => $body,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, list<string|array{type:string, items:list<string>}>>  $sections
     */
    private static function htmlFromSections(array $sections): string
    {
        $parts = [];
        foreach ($sections as $heading => $blocks) {
            $parts[] = '<h2>'.e($heading).'</h2>';
            foreach ($blocks as $block) {
                if (is_array($block) && ($block['type'] ?? '') === 'ul') {
                    $parts[] = '<ul>';
                    foreach ($block['items'] as $li) {
                        $parts[] = '<li>'.e($li).'</li>';
                    }
                    $parts[] = '</ul>';
                } elseif (is_string($block)) {
                    $parts[] = '<p>'.e($block).'</p>';
                }
            }
        }

        return '<div class="bc-article-body">'.implode("\n", $parts).'</div>';
    }
}
