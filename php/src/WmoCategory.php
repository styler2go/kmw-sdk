<?php

declare(strict_types=1);

namespace Kmw\Sdk;

/**
 * Rough group of a WMO present weather code (code table 4677, 0–99), see
 * Units::classifyWmoCode().
 *
 * | Case           | Codes                                              |
 * | -------------- | -------------------------------------------------- |
 * | `None`         | 0–3 (no significant weather)                       |
 * | `Haze`         | 4–9 (haze, smoke, dust)                            |
 * | `Mist`         | 10–12 (mist, shallow fog)                          |
 * | `Nearby`       | 13–19 (lightning, squalls, precipitation in sight) |
 * | `Recent`       | 20–29 (weather in the past hour, not now)          |
 * | `Duststorm`    | 30–35                                              |
 * | `BlowingSnow`  | 36–39                                              |
 * | `Fog`          | 40–49                                              |
 * | `Drizzle`      | 50–59                                              |
 * | `Rain`         | 60–69                                              |
 * | `Snow`         | 70–79 (solid precipitation, not showers)           |
 * | `Showers`      | 80–90                                              |
 * | `Thunderstorm` | 91–99                                              |
 */
enum WmoCategory: string
{
    case None = 'none';
    case Haze = 'haze';
    case Mist = 'mist';
    case Nearby = 'nearby';
    case Recent = 'recent';
    case Duststorm = 'duststorm';
    case BlowingSnow = 'blowingSnow';
    case Fog = 'fog';
    case Drizzle = 'drizzle';
    case Rain = 'rain';
    case Snow = 'snow';
    case Showers = 'showers';
    case Thunderstorm = 'thunderstorm';
}
