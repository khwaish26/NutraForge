#!/usr/bin/env python3
"""
NutraForge AI-Based Diet Generator (Rule-Based ML Engine)

Calculates daily caloric needs using the Harris-Benedict equation, adjusts
targets based on BMI category, activity level, and fitness goal, and selects
personalized Indian meal plans for vegetarian and non-vegetarian preferences.

Usage:
    python ml/diet_generator.py --bmi 24.5 --age 25 --gender male --activity moderate --goal weight_loss --diet vegetarian
"""

from __future__ import annotations

import argparse
import json
import sys
from typing import Any, Dict, List, Optional, Tuple


ACTIVITY_MULTIPLIERS: Dict[str, float] = {
    "sedentary": 1.2,
    "light": 1.375,
    "moderate": 1.55,
    "active": 1.725,
    "very_active": 1.9,
}

MEAL_SLOTS: List[Tuple[str, str, float]] = [
    ("breakfast", "Breakfast", 0.25),
    ("morning_snack", "Morning Snack", 0.10),
    ("lunch", "Lunch", 0.30),
    ("evening_snack", "Evening Snack", 0.10),
    ("dinner", "Dinner", 0.25),
]


# Curated Indian & healthy meal templates categorized by dietary preference, goal, and meal slot.
# Base nutrition values serve as macro profiles that are proportionally scaled to the user's target calories.
MEAL_DATABASE: Dict[str, Dict[str, Dict[str, List[Dict[str, Any]]]]] = {
    "vegetarian": {
        "weight_loss": {
            "breakfast": [
                {
                    "name": "Moong Dal Chilla & Mint Chutney",
                    "items": [
                        "2 Moong Dal Chillas stuffed with grated paneer & spinach",
                        "2 tbsp fresh mint-coriander chutney",
                        "1 cup green tea (unsweetened)",
                    ],
                    "calories": 360,
                    "protein": 22,
                    "carbs": 40,
                    "fat": 11,
                    "tags": ["high_protein", "low_gi", "light"],
                },
                {
                    "name": "Vegetable Oats Upma & Sprouts Bowl",
                    "items": [
                        "1 bowl masala rolled oats with carrots, peas & bell peppers",
                        "1/2 cup steamed moong sprouts with lemon",
                        "5 soaked almonds",
                    ],
                    "calories": 350,
                    "protein": 18,
                    "carbs": 46,
                    "fat": 10,
                    "tags": ["high_fiber", "balanced"],
                },
            ],
            "morning_snack": [
                {
                    "name": "Roasted Makhana & Guava",
                    "items": [
                        "1 cup dry-roasted makhana (fox nuts) with black pepper",
                        "1 medium fresh guava",
                    ],
                    "calories": 150,
                    "protein": 5,
                    "carbs": 25,
                    "fat": 3,
                    "tags": ["low_cal", "high_fiber"],
                },
                {
                    "name": "Spiced Buttermilk & Chia",
                    "items": [
                        "1 tall glass chaas (buttermilk) with roasted cumin & 1 tsp chia seeds",
                        "1 small apple",
                    ],
                    "calories": 145,
                    "protein": 6,
                    "carbs": 22,
                    "fat": 3,
                    "tags": ["gut_health", "hydrating"],
                },
            ],
            "lunch": [
                {
                    "name": "Multigrain Roti, Palak Paneer & Dal",
                    "items": [
                        "2 small multigrain rotis (jowar-wheat)",
                        "1 cup low-oil palak paneer (100g paneer)",
                        "1/2 cup yellow moong dal tadka",
                        "1 bowl cucumber-tomato-onion kachumber salad",
                    ],
                    "calories": 480,
                    "protein": 28,
                    "carbs": 52,
                    "fat": 17,
                    "tags": ["high_protein", "iron_rich"],
                },
                {
                    "name": "Brown Rice, Rajma & Curd Bowl",
                    "items": [
                        "1 cup cooked brown rice",
                        "1 cup home-style rajma masala (minimal oil)",
                        "1/2 cup low-fat plain curd with jeera",
                        "1 bowl mixed green salad",
                    ],
                    "calories": 470,
                    "protein": 22,
                    "carbs": 66,
                    "fat": 12,
                    "tags": ["high_fiber", "satiating"],
                },
            ],
            "evening_snack": [
                {
                    "name": "Roasted Chana & Green Tea",
                    "items": [
                        "30g roasted kala chana (black chickpeas)",
                        "1 cup tulsi green tea",
                        "1/2 cucumber sliced with chaat masala",
                    ],
                    "calories": 150,
                    "protein": 8,
                    "carbs": 22,
                    "fat": 3,
                    "tags": ["high_protein", "crunchy"],
                },
                {
                    "name": "Sprouted Bhel & Herbal Tea",
                    "items": [
                        "1 small bowl sprouted matki & puffed rice bhel with lemon",
                        "1 cup ginger-lemon herbal infusion",
                    ],
                    "calories": 155,
                    "protein": 7,
                    "carbs": 25,
                    "fat": 3,
                    "tags": ["light", "antioxidant"],
                },
            ],
            "dinner": [
                {
                    "name": "Quinoa Vegetable Khichdi & Stir-Fried Tofu",
                    "items": [
                        "1 bowl quinoa-moong dal vegetable khichdi",
                        "80g grilled spiced tofu cubes",
                        "1 bowl clear vegetable soup",
                    ],
                    "calories": 400,
                    "protein": 24,
                    "carbs": 46,
                    "fat": 12,
                    "tags": ["light_dinner", "high_protein"],
                },
                {
                    "name": "Tandoori Paneer Tikka & Sauteed Greens",
                    "items": [
                        "120g air-fried/tandoori paneer tikka with bell peppers",
                        "1 multigrain phulka",
                        "1 bowl sauteed broccoli, beans & bottle gourd",
                    ],
                    "calories": 390,
                    "protein": 26,
                    "carbs": 34,
                    "fat": 16,
                    "tags": ["low_carb", "high_protein"],
                },
            ],
        },
        "weight_gain": {
            "breakfast": [
                {
                    "name": "Paneer Paratha, Curd & Banana Shake",
                    "items": [
                        "2 whole-wheat paneer stuffed parathas with 1 tsp desi ghee",
                        "1/2 cup thick fresh curd",
                        "1 glass banana-almond-oats smoothie",
                    ],
                    "calories": 650,
                    "protein": 26,
                    "carbs": 82,
                    "fat": 24,
                    "tags": ["calorie_dense", "high_carb"],
                },
                {
                    "name": "Peanut Butter Oats & Besan Chilla",
                    "items": [
                        "1 large bowl oats cooked in full-cream milk with 1.5 tbsp peanut butter & dates",
                        "2 besan-paneer chillas",
                    ],
                    "calories": 640,
                    "protein": 28,
                    "carbs": 78,
                    "fat": 23,
                    "tags": ["high_protein", "energy_rich"],
                },
            ],
            "morning_snack": [
                {
                    "name": "Dry Fruits & Paneer Cubes",
                    "items": [
                        "10 almonds, 4 walnut halves, 2 Medjool dates & 1 tbsp raisins",
                        "50g lightly spiced pan-tossed paneer",
                    ],
                    "calories": 290,
                    "protein": 12,
                    "carbs": 28,
                    "fat": 15,
                    "tags": ["healthy_fats", "nutrient_dense"],
                },
                {
                    "name": "Mango/Banana Lassi & Roasted Peanuts",
                    "items": [
                        "1 tall glass sweet yogurt lassi with mango or banana",
                        "25g roasted salted peanuts",
                    ],
                    "calories": 300,
                    "protein": 11,
                    "carbs": 38,
                    "fat": 12,
                    "tags": ["probiotic", "calorie_dense"],
                },
            ],
            "lunch": [
                {
                    "name": "Ghee Roti, Jeera Rice, Dal Makhani & Kadai Paneer",
                    "items": [
                        "2 whole-wheat rotis brushed with ghee",
                        "1 cup basmati jeera rice",
                        "1 cup kadai paneer",
                        "3/4 cup creamy dal makhani & sliced onion salad",
                    ],
                    "calories": 780,
                    "protein": 30,
                    "carbs": 98,
                    "fat": 28,
                    "tags": ["balanced_surplus", "traditional"],
                },
                {
                    "name": "Chole Bhature/Kulcha Alternative: Whole-Wheat Kulcha & Chole",
                    "items": [
                        "2 whole-wheat stuffed aloo-paneer kulchas",
                        "1.5 cups Amritsari chole (chickpea curry)",
                        "1 cup boondi raita & 1/2 cup pulao",
                    ],
                    "calories": 760,
                    "protein": 28,
                    "carbs": 104,
                    "fat": 24,
                    "tags": ["high_carb", "high_protein"],
                },
            ],
            "evening_snack": [
                {
                    "name": "Peanut Butter Banana Toast & Milk",
                    "items": [
                        "2 slices multigrain bread with 2 tbsp peanut butter & sliced banana",
                        "1 cup warm turmeric-cardamom milk",
                    ],
                    "calories": 320,
                    "protein": 14,
                    "carbs": 42,
                    "fat": 12,
                    "tags": ["pre_workout", "energy_rich"],
                },
                {
                    "name": "Paneer-Corn Sandwich & Trail Mix",
                    "items": [
                        "1 grilled paneer & sweet corn whole-wheat sandwich",
                        "20g mixed seeds & cashew trail mix",
                    ],
                    "calories": 310,
                    "protein": 15,
                    "carbs": 34,
                    "fat": 13,
                    "tags": ["high_protein", "filling"],
                },
            ],
            "dinner": [
                {
                    "name": "Veg Pulao, Soya Chunks Curry & Dal",
                    "items": [
                        "1.5 cups vegetable & cashew pulao",
                        "1 cup high-protein soya chunks & peas masala",
                        "1/2 cup thick toor dal fry with 1 tsp ghee",
                    ],
                    "calories": 660,
                    "protein": 34,
                    "carbs": 84,
                    "fat": 20,
                    "tags": ["high_protein", "recovery"],
                },
                {
                    "name": "Roti, Malai Kofta/Paneer Bhurji & Khichdi",
                    "items": [
                        "2 whole-wheat rotis with ghee",
                        "1 cup paneer bhurji",
                        "1 cup moong dal-rice khichdi",
                    ],
                    "calories": 650,
                    "protein": 28,
                    "carbs": 80,
                    "fat": 23,
                    "tags": ["comfort", "calorie_dense"],
                },
            ],
        },
        "maintain": {
            "breakfast": [
                {
                    "name": "Vegetable Poha with Peanuts & Curd",
                    "items": [
                        "1.5 cups vegetable poha with roasted peanuts & curry leaves",
                        "1/2 cup fresh plain curd",
                        "1 seasonal fruit (papaya or apple)",
                    ],
                    "calories": 450,
                    "protein": 15,
                    "carbs": 64,
                    "fat": 14,
                    "tags": ["balanced", "classic"],
                },
                {
                    "name": "Idli, Sambar & Coconut Chutney",
                    "items": [
                        "3 steamed rava/rice-lentil idlis",
                        "1.5 cups mixed-vegetable drumstick sambar",
                        "2 tbsp fresh coconut-roasted chana chutney",
                    ],
                    "calories": 460,
                    "protein": 17,
                    "carbs": 68,
                    "fat": 12,
                    "tags": ["fermented", "gut_health"],
                },
            ],
            "morning_snack": [
                {
                    "name": "Mixed Fruit & Soaked Almonds",
                    "items": [
                        "1 cup seasonal fruit bowl (pomegranate & banana)",
                        "8 soaked almonds & 2 walnuts",
                    ],
                    "calories": 190,
                    "protein": 5,
                    "carbs": 26,
                    "fat": 8,
                    "tags": ["micronutrients", "antioxidant"],
                },
                {
                    "name": "Coconut Water & Roasted Pumpkin Seeds",
                    "items": [
                        "1 glass fresh tender coconut water",
                        "1.5 tbsp roasted pumpkin & sunflower seeds",
                    ],
                    "calories": 185,
                    "protein": 7,
                    "carbs": 18,
                    "fat": 10,
                    "tags": ["hydrating", "minerals"],
                },
            ],
            "lunch": [
                {
                    "name": "Balanced Indian Thali (Roti, Rice, Dal, Sabzi)",
                    "items": [
                        "2 whole-wheat phulkas",
                        "1/2 cup steamed basmati/sona masoori rice",
                        "1 cup toor/masoor dal tadka",
                        "1 cup bhindi/aloo-gobi dry sabzi & 1/2 cup raita",
                    ],
                    "calories": 580,
                    "protein": 22,
                    "carbs": 82,
                    "fat": 18,
                    "tags": ["complete_thali", "balanced"],
                },
                {
                    "name": "Paneer & Chickpea Salad with Roti",
                    "items": [
                        "2 whole-wheat rotis",
                        "1 cup chana masala",
                        "80g grilled paneer with mixed greens & lemon dressing",
                    ],
                    "calories": 570,
                    "protein": 27,
                    "carbs": 66,
                    "fat": 21,
                    "tags": ["high_protein", "high_fiber"],
                },
            ],
            "evening_snack": [
                {
                    "name": "Masala Chai & Roasted Fox Nuts",
                    "items": [
                        "1 cup low-sugar ginger masala chai",
                        "1 cup lightly ghee-roasted makhana with turmeric",
                    ],
                    "calories": 190,
                    "protein": 6,
                    "carbs": 24,
                    "fat": 7,
                    "tags": ["evening_comfort", "light"],
                },
                {
                    "name": "Dhokla & Mint Chutney",
                    "items": [
                        "3 pieces steamed khaman dhokla",
                        "2 tbsp coriander-mint chutney",
                    ],
                    "calories": 200,
                    "protein": 8,
                    "carbs": 28,
                    "fat": 6,
                    "tags": ["fermented", "balanced"],
                },
            ],
            "dinner": [
                {
                    "name": "Dal Tadka, Jeera Roti & Mixed Veg Sabzi",
                    "items": [
                        "2 multigrain rotis",
                        "1 cup mixed vegetable sabzi (carrot, beans, peas, paneer)",
                        "3/4 cup yellow moong-masoor dal",
                    ],
                    "calories": 490,
                    "protein": 21,
                    "carbs": 64,
                    "fat": 16,
                    "tags": ["home_style", "easy_digest"],
                },
                {
                    "name": "Soya Keema Matar & Phulka",
                    "items": [
                        "1 cup spiced soya granules & green peas",
                        "2 whole-wheat phulkas",
                        "1 bowl cucumber-mint raita",
                    ],
                    "calories": 480,
                    "protein": 28,
                    "carbs": 56,
                    "fat": 15,
                    "tags": ["high_protein", "light"],
                },
            ],
        },
    },
    "non_vegetarian": {
        "weight_loss": {
            "breakfast": [
                {
                    "name": "Masala Egg White Omelette & Multigrain Toast",
                    "items": [
                        "3 egg whites + 1 whole egg vegetable bhurji/omelette",
                        "1 slice toasted multigrain bread",
                        "1 cup black coffee or green tea",
                    ],
                    "calories": 350,
                    "protein": 26,
                    "carbs": 26,
                    "fat": 14,
                    "tags": ["high_protein", "low_carb"],
                },
                {
                    "name": "Boiled Eggs & Vegetable Oats Bowl",
                    "items": [
                        "2 boiled eggs with black pepper & rock salt",
                        "1 small bowl savoury masala oats with veggies",
                    ],
                    "calories": 360,
                    "protein": 22,
                    "carbs": 36,
                    "fat": 13,
                    "tags": ["high_protein", "satiating"],
                },
            ],
            "morning_snack": [
                {
                    "name": "Papaya Bowl & Soaked Almonds",
                    "items": [
                        "1 cup fresh papaya cubes with lime juice",
                        "6 soaked almonds",
                    ],
                    "calories": 145,
                    "protein": 4,
                    "carbs": 20,
                    "fat": 5,
                    "tags": ["digestive", "low_cal"],
                },
                {
                    "name": "Spiced Buttermilk & Cucumber",
                    "items": [
                        "1 glass mint-jeera chaas",
                        "1 sliced cucumber with chaat masala",
                    ],
                    "calories": 135,
                    "protein": 6,
                    "carbs": 16,
                    "fat": 4,
                    "tags": ["hydrating", "light"],
                },
            ],
            "lunch": [
                {
                    "name": "Tandoori Chicken Breast, Roti & Kachumber",
                    "items": [
                        "150g grilled/tandoori chicken breast",
                        "1.5 multigrain rotis",
                        "1/2 cup yellow dal & 1 large bowl kachumber salad",
                    ],
                    "calories": 480,
                    "protein": 42,
                    "carbs": 42,
                    "fat": 14,
                    "tags": ["lean_protein", "fat_loss"],
                },
                {
                    "name": "Kerala Fish Curry & Brown Rice",
                    "items": [
                        "140g Rohu/Surmai fish curry (light coconut milk)",
                        "3/4 cup cooked brown rice",
                        "1 bowl stir-fried cabbage & beans thoran",
                    ],
                    "calories": 470,
                    "protein": 34,
                    "carbs": 48,
                    "fat": 15,
                    "tags": ["omega3", "balanced"],
                },
            ],
            "evening_snack": [
                {
                    "name": "Roasted Makhana & Boiled Egg Whites",
                    "items": [
                        "2 boiled egg whites",
                        "3/4 cup dry-roasted makhana",
                        "1 cup green tea",
                    ],
                    "calories": 155,
                    "protein": 11,
                    "carbs": 18,
                    "fat": 3,
                    "tags": ["high_protein", "low_fat"],
                },
                {
                    "name": "Chicken Clear Soup",
                    "items": [
                        "1 large bowl shredded chicken & vegetable clear soup",
                        "1/2 cup roasted chana",
                    ],
                    "calories": 160,
                    "protein": 15,
                    "carbs": 15,
                    "fat": 4,
                    "tags": ["warm", "satiating"],
                },
            ],
            "dinner": [
                {
                    "name": "Grilled Pepper Chicken & Sauteed Vegetables",
                    "items": [
                        "160g lemon-pepper grilled chicken breast",
                        "1 bowl sauteed zucchini, broccoli & bell peppers",
                        "1 small bowl tomato-lentil soup",
                    ],
                    "calories": 390,
                    "protein": 40,
                    "carbs": 24,
                    "fat": 14,
                    "tags": ["low_carb", "high_protein"],
                },
                {
                    "name": "Egg Curry & Jowar Bhakri",
                    "items": [
                        "2 boiled eggs in light onion-tomato gravy",
                        "1 jowar/multigrain bhakri",
                        "1 bowl mixed green salad",
                    ],
                    "calories": 385,
                    "protein": 24,
                    "carbs": 36,
                    "fat": 15,
                    "tags": ["home_style", "moderate_carb"],
                },
            ],
        },
        "weight_gain": {
            "breakfast": [
                {
                    "name": "4-Egg Masala Omelette, Toast & Banana Shake",
                    "items": [
                        "3 whole eggs + 1 egg white masala omelette cooked in 1 tsp butter",
                        "2 slices whole-wheat toast",
                        "1 tall banana-oats-peanut butter shake",
                    ],
                    "calories": 660,
                    "protein": 34,
                    "carbs": 68,
                    "fat": 27,
                    "tags": ["muscle_gain", "calorie_dense"],
                },
                {
                    "name": "Keema Paratha & Boiled Eggs",
                    "items": [
                        "2 whole-wheat chicken keema stuffed parathas",
                        "2 boiled eggs",
                        "1/2 cup curd",
                    ],
                    "calories": 650,
                    "protein": 36,
                    "carbs": 64,
                    "fat": 26,
                    "tags": ["high_protein", "traditional"],
                },
            ],
            "morning_snack": [
                {
                    "name": "Mixed Nuts, Dates & Boiled Eggs",
                    "items": [
                        "2 boiled whole eggs",
                        "10 almonds, 4 cashews & 3 dates",
                    ],
                    "calories": 295,
                    "protein": 15,
                    "carbs": 22,
                    "fat": 16,
                    "tags": ["healthy_fats", "high_protein"],
                },
                {
                    "name": "Chicken Tikka Roll (Mini) & Fruit",
                    "items": [
                        "1 whole-wheat mini chicken tikka wrap",
                        "1 ripe banana",
                    ],
                    "calories": 310,
                    "protein": 18,
                    "carbs": 38,
                    "fat": 9,
                    "tags": ["post_morning", "energy_rich"],
                },
            ],
            "lunch": [
                {
                    "name": "Butter/Home-Style Chicken Curry, Rice & Roti",
                    "items": [
                        "180g chicken curry (home-style)",
                        "1.5 cups steamed basmati rice",
                        "2 whole-wheat rotis & 1/2 cup dal fry",
                    ],
                    "calories": 790,
                    "protein": 46,
                    "carbs": 92,
                    "fat": 24,
                    "tags": ["anabolic", "high_carb"],
                },
                {
                    "name": "Hyderabadi Chicken Biryani & Raita",
                    "items": [
                        "2 cups home-style chicken biryani (180g chicken)",
                        "1 boiled egg",
                        "1 cup cucumber-onion raita",
                    ],
                    "calories": 770,
                    "protein": 44,
                    "carbs": 88,
                    "fat": 25,
                    "tags": ["calorie_dense", "classic"],
                },
            ],
            "evening_snack": [
                {
                    "name": "Shredded Chicken Sandwich & Milk",
                    "items": [
                        "1 grilled whole-wheat shredded chicken & mint mayo sandwich",
                        "1 glass warm milk with 1 tsp honey",
                    ],
                    "calories": 325,
                    "protein": 22,
                    "carbs": 36,
                    "fat": 10,
                    "tags": ["pre_workout", "high_protein"],
                },
                {
                    "name": "Egg Bhurji Pav (Whole-Wheat)",
                    "items": [
                        "2-egg spiced bhurji",
                        "2 whole-wheat pavs lightly toasted in butter",
                    ],
                    "calories": 330,
                    "protein": 18,
                    "carbs": 36,
                    "fat": 12,
                    "tags": ["street_healthy", "energy_rich"],
                },
            ],
            "dinner": [
                {
                    "name": "Grilled Salmon/Fish, Sweet Potato & Roti",
                    "items": [
                        "170g pan-seared masala fish fillet",
                        "1 cup roasted sweet potato & greens",
                        "2 whole-wheat rotis with 1/2 cup dal",
                    ],
                    "calories": 650,
                    "protein": 40,
                    "carbs": 74,
                    "fat": 20,
                    "tags": ["omega3", "recovery"],
                },
                {
                    "name": "Chicken Keema Matar & Jeera Rice",
                    "items": [
                        "180g minced chicken & green peas masala",
                        "1.5 cups jeera rice",
                        "1 bowl mixed vegetable salad",
                    ],
                    "calories": 660,
                    "protein": 42,
                    "carbs": 76,
                    "fat": 19,
                    "tags": ["high_protein", "muscle_recovery"],
                },
            ],
        },
        "maintain": {
            "breakfast": [
                {
                    "name": "Egg Bhurji, Multigrain Phulka & Fruit",
                    "items": [
                        "2-egg vegetable bhurji",
                        "2 multigrain phulkas",
                        "1 small bowl fresh pomegranate/apple",
                    ],
                    "calories": 450,
                    "protein": 20,
                    "carbs": 52,
                    "fat": 17,
                    "tags": ["balanced", "home_style"],
                },
                {
                    "name": "Chicken Omelette & Oats Upma",
                    "items": [
                        "2-egg omelette with 40g shredded chicken & veggies",
                        "1 small bowl vegetable oats upma",
                    ],
                    "calories": 460,
                    "protein": 28,
                    "carbs": 44,
                    "fat": 18,
                    "tags": ["high_protein", "sustained_energy"],
                },
            ],
            "morning_snack": [
                {
                    "name": "Greek Yogurt/Curd & Mixed Berries/Nuts",
                    "items": [
                        "1 cup hung curd / plain yogurt",
                        "6 almonds & 1 tbsp flax/chia seeds",
                        "1 small pear or apple",
                    ],
                    "calories": 195,
                    "protein": 10,
                    "carbs": 20,
                    "fat": 8,
                    "tags": ["probiotic", "balanced"],
                },
                {
                    "name": "Boiled Egg & Coconut Water",
                    "items": [
                        "1 boiled whole egg with black pepper",
                        "1 glass fresh tender coconut water",
                        "5 walnuts/almonds",
                    ],
                    "calories": 185,
                    "protein": 9,
                    "carbs": 14,
                    "fat": 10,
                    "tags": ["hydrating", "clean"],
                },
            ],
            "lunch": [
                {
                    "name": "Home-Style Chicken Curry, Rice, Roti & Dal",
                    "items": [
                        "130g home-style chicken curry",
                        "1/2 cup steamed rice + 1 whole-wheat roti",
                        "1/2 cup yellow dal & 1 bowl cucumber salad",
                    ],
                    "calories": 580,
                    "protein": 34,
                    "carbs": 66,
                    "fat": 19,
                    "tags": ["balanced", "traditional"],
                },
                {
                    "name": "Goan/Bengali Fish Curry, Rice & Greens",
                    "items": [
                        "140g fish curry",
                        "1 cup steamed rice",
                        "1 cup stir-fried spinach & green beans",
                    ],
                    "calories": 570,
                    "protein": 32,
                    "carbs": 68,
                    "fat": 18,
                    "tags": ["omega3", "micronutrients"],
                },
            ],
            "evening_snack": [
                {
                    "name": "Tandoori Chicken Skewers & Mint Tea",
                    "items": [
                        "80g grilled chicken tikka skewers",
                        "1 cup ginger-mint tea (unsweetened)",
                    ],
                    "calories": 190,
                    "protein": 20,
                    "carbs": 8,
                    "fat": 8,
                    "tags": ["high_protein", "light"],
                },
                {
                    "name": "Egg-Avocado/Hummus Toast",
                    "items": [
                        "1 slice multigrain toast with 2 tbsp hummus & 1 boiled egg",
                        "1 cup masala chai (low sugar)",
                    ],
                    "calories": 205,
                    "protein": 11,
                    "carbs": 21,
                    "fat": 9,
                    "tags": ["balanced", "healthy_fats"],
                },
            ],
            "dinner": [
                {
                    "name": "Grilled Herb Chicken, Dal & Phulka",
                    "items": [
                        "130g grilled herb chicken",
                        "1 multigrain phulka",
                        "3/4 cup moong dal & 1 bowl steamed broccoli-carrots",
                    ],
                    "calories": 485,
                    "protein": 36,
                    "carbs": 48,
                    "fat": 15,
                    "tags": ["light_dinner", "high_protein"],
                },
                {
                    "name": "Masala Fish Tikka & Khichdi",
                    "items": [
                        "130g baked/tawa masala fish",
                        "1 cup vegetable moong dal khichdi",
                        "1/2 cup mint raita",
                    ],
                    "calories": 495,
                    "protein": 34,
                    "carbs": 52,
                    "fat": 16,
                    "tags": ["easy_digest", "omega3"],
                },
            ],
        },
    },
}


BMI_TIPS: Dict[str, List[str]] = {
    "Underweight": [
        "Focus on nutrient-dense, calorie-rich whole foods such as nuts, seeds, paneer, ghee, bananas, and complex carbs rather than empty junk calories.",
        "Eat smaller, frequent meals (every 3-4 hours) and pair strength training with adequate protein to build lean muscle mass safely.",
        "Avoid drinking large amounts of water right before meals so you don't feel full prematurely.",
    ],
    "Normal": [
        "Your BMI is in the healthy range. Prioritize whole grains, seasonal vegetables, lean proteins, and consistent meal timings to sustain metabolic health.",
        "Combine 150+ minutes of moderate aerobic activity per week with 2-3 days of resistance training.",
        "Stay hydrated with 2.5 to 3 litres of water daily and aim for 7-8 hours of quality sleep for optimal recovery.",
    ],
    "Overweight": [
        "Aim for a sustainable 350-500 kcal daily deficit while keeping protein intake high to preserve lean muscle and stay full longer.",
        "Fill half your lunch and dinner plates with fiber-rich non-starchy vegetables and salads before eating calorie-dense carbs.",
        "Replace refined sugars and deep-fried snacks with roasted chana, makhana, buttermilk, and whole fruits.",
    ],
    "Obese": [
        "Adopt a gradual, medically sensible calorie deficit alongside low-impact daily movement such as brisk walking, cycling, or swimming.",
        "Prioritize low-glycemic Indian staples like moong dal, multigrain rotis, leafy greens, and lean proteins to stabilize blood sugar and curb cravings.",
        "Limit sugary beverages, late-night heavy dinners, and ultra-processed foods; consult a healthcare professional before starting intense workouts.",
    ],
}


def classify_bmi(bmi: float) -> str:
    """Return standard WHO BMI category label."""
    if bmi < 18.5:
        return "Underweight"
    if bmi < 25.0:
        return "Normal"
    if bmi < 30.0:
        return "Overweight"
    return "Obese"


def normalize_diet_preference(diet: str) -> str:
    """Normalize dietary preference argument to 'vegetarian' or 'non_vegetarian'."""
    cleaned = diet.strip().lower().replace("-", "_")
    if cleaned in ("veg", "vegetarian"):
        return "vegetarian"
    if cleaned in ("non_veg", "nonveg", "non_vegetarian"):
        return "non_vegetarian"
    raise ValueError(f"Unsupported dietary preference: {diet}")


def calculate_harris_benedict_bmr(
    bmi: float,
    age: int,
    gender: str,
    weight_kg: Optional[float] = None,
    height_cm: Optional[float] = None,
) -> Tuple[float, float, float]:
    """
    Calculate Basal Metabolic Rate (BMR) using the Revised Harris-Benedict equation.

    When height/weight are not passed directly, height is estimated from gender
    and weight is derived from BMI = weight_kg / (height_m ** 2).
    """
    resolved_height = height_cm if height_cm is not None else (170.0 if gender == "male" else 158.0)
    resolved_weight = weight_kg if weight_kg is not None else bmi * ((resolved_height / 100.0) ** 2)

    if gender == "male":
        bmr = 88.362 + (13.397 * resolved_weight) + (4.799 * resolved_height) - (5.677 * age)
    else:
        bmr = 447.593 + (9.247 * resolved_weight) + (3.098 * resolved_height) - (4.330 * age)

    return round(bmr, 1), round(resolved_weight, 1), round(resolved_height, 1)


def compute_calorie_and_macro_targets(
    tdee: float,
    bmi_category: str,
    gender: str,
    goal: str,
) -> Tuple[int, Dict[str, Any]]:
    """
    Apply rule-based ML adjustments to compute target calories and macro split.
    """
    calorie_adjustments: Dict[Tuple[str, str], int] = {
        ("weight_loss", "Obese"): -600,
        ("weight_loss", "Overweight"): -500,
        ("weight_loss", "Normal"): -350,
        ("weight_loss", "Underweight"): -150,
        ("weight_gain", "Underweight"): 550,
        ("weight_gain", "Normal"): 400,
        ("weight_gain", "Overweight"): 250,
        ("weight_gain", "Obese"): 150,
        ("maintain", "Underweight"): 150,
        ("maintain", "Normal"): 0,
        ("maintain", "Overweight"): -100,
        ("maintain", "Obese"): -200,
    }

    adjustment = calorie_adjustments.get((goal, bmi_category), 0)
    raw_target = tdee + adjustment

    min_calories = 1500 if gender == "male" else 1200
    daily_calories = int(round(max(min_calories, min(4200, raw_target)) / 10.0) * 10)

    # Macro ratios (protein, carbs, fat) tailored by goal and BMI category
    if goal == "weight_loss":
        ratios = (0.32, 0.38, 0.30) if bmi_category in ("Overweight", "Obese") else (0.30, 0.40, 0.30)
    elif goal == "weight_gain":
        ratios = (0.25, 0.50, 0.25)
    else:
        ratios = (0.25, 0.45, 0.30)

    protein_g = int(round((daily_calories * ratios[0]) / 4.0))
    carbs_g = int(round((daily_calories * ratios[1]) / 4.0))
    fat_g = int(round((daily_calories * ratios[2]) / 9.0))

    macros = {
        "protein": protein_g,
        "carbs": carbs_g,
        "fat": fat_g,
        "protein_pct": int(round(ratios[0] * 100)),
        "carbs_pct": int(round(ratios[1] * 100)),
        "fat_pct": int(round(ratios[2] * 100)),
    }
    return daily_calories, macros


def score_meal_candidate(
    candidate: Dict[str, Any],
    bmi_category: str,
    age: int,
    activity: str,
    goal: str,
) -> float:
    """
    Score a meal template using a deterministic rule-based ML feature matcher.
    """
    tags = set(candidate.get("tags", []))
    score = 1.0

    # Protein density bonus for weight loss or high activity
    protein_ratio = (candidate["protein"] * 4.0) / max(candidate["calories"], 1)
    if goal == "weight_loss" or activity in ("active", "very_active"):
        score += protein_ratio * 2.5

    if bmi_category in ("Overweight", "Obese") and ({"low_carb", "low_gi", "high_fiber", "lean_protein"} & tags):
        score += 0.8
    if bmi_category == "Underweight" and ({"calorie_dense", "healthy_fats", "energy_rich"} & tags):
        score += 0.8
    if age >= 45 and ({"gut_health", "easy_digest", "omega3", "light_dinner"} & tags):
        score += 0.7
    if age < 30 and ({"high_protein", "pre_workout", "muscle_recovery"} & tags):
        score += 0.5
    if activity == "sedentary" and ({"light", "high_fiber", "low_cal"} & tags):
        score += 0.5

    return score


def scale_meal(
    template: Dict[str, Any],
    slot_key: str,
    slot_label: str,
    target_calories: int,
) -> Dict[str, Any]:
    """Scale a meal template's calories and macros to match the slot's target."""
    base_cal = max(template["calories"], 1)
    factor = target_calories / base_cal

    protein = max(1, int(round(template["protein"] * factor)))
    carbs = max(1, int(round(template["carbs"] * factor)))
    fat = max(1, int(round(template["fat"] * factor)))

    return {
        "slot": slot_key,
        "meal_type": slot_label,
        "name": template["name"],
        "items": list(template["items"]),
        "calories": target_calories,
        "protein": protein,
        "carbs": carbs,
        "fat": fat,
    }


def generate_diet_plan(
    bmi: float,
    age: int,
    gender: str,
    activity: str,
    goal: str,
    diet_preference: str,
    weight_kg: Optional[float] = None,
    height_cm: Optional[float] = None,
) -> Dict[str, Any]:
    """Generate a complete personalized daily diet plan dictionary."""
    bmi_category = classify_bmi(bmi)
    bmr, est_weight, est_height = calculate_harris_benedict_bmr(
        bmi=bmi,
        age=age,
        gender=gender,
        weight_kg=weight_kg,
        height_cm=height_cm,
    )
    tdee = round(bmr * ACTIVITY_MULTIPLIERS[activity], 1)
    daily_calories, macros = compute_calorie_and_macro_targets(
        tdee=tdee,
        bmi_category=bmi_category,
        gender=gender,
        goal=goal,
    )

    slot_pool = MEAL_DATABASE[diet_preference][goal]
    meals: List[Dict[str, Any]] = []
    allocated_calories = 0

    for idx, (slot_key, slot_label, cal_share) in enumerate(MEAL_SLOTS):
        candidates = slot_pool[slot_key]
        best_candidate = max(
            candidates,
            key=lambda c: score_meal_candidate(c, bmi_category, age, activity, goal),
        )
        if idx == len(MEAL_SLOTS) - 1:
            slot_calories = max(100, daily_calories - allocated_calories)
        else:
            slot_calories = int(round((daily_calories * cal_share) / 5.0) * 5)
            allocated_calories += slot_calories

        meals.append(scale_meal(best_candidate, slot_key, slot_label, slot_calories))

    # Build personalized tips combining BMI category & fitness goal
    tips = list(BMI_TIPS[bmi_category])
    if goal == "weight_loss" and bmi_category == "Underweight":
        tips.insert(
            0,
            "Note: Your BMI is already in the Underweight range. Consider switching to 'Maintain Weight' or 'Weight Gain' instead of a calorie deficit.",
        )
    elif goal == "weight_gain" and bmi_category in ("Overweight", "Obese"):
        tips.insert(
            0,
            "Note: Your BMI is currently above normal. Focus on strength training and clean protein rather than high-fat calorie surpluses.",
        )

    return {
        "status": "success",
        "model": "NutraForge Rule-Based ML Recommender v1.0",
        "inputs": {
            "bmi": round(bmi, 2),
            "age": age,
            "gender": gender,
            "activity": activity,
            "goal": goal,
            "diet_preference": diet_preference,
            "estimated_weight_kg": est_weight,
            "estimated_height_cm": est_height,
        },
        "bmi_category": bmi_category,
        "bmr": bmr,
        "tdee": tdee,
        "daily_calories": daily_calories,
        "macros": macros,
        "meals": meals,
        "tips": tips,
    }


def build_arg_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        description="NutraForge AI Diet Generator (Rule-Based ML Model)"
    )
    parser.add_argument("--bmi", type=float, required=True, help="Body Mass Index (e.g., 24.5)")
    parser.add_argument("--age", type=int, required=True, help="Age in years (10-100)")
    parser.add_argument(
        "--gender",
        type=str,
        required=True,
        choices=["male", "female"],
        help="Biological gender (male or female)",
    )
    parser.add_argument(
        "--activity",
        type=str,
        required=True,
        choices=list(ACTIVITY_MULTIPLIERS.keys()),
        help="Activity level",
    )
    parser.add_argument(
        "--goal",
        type=str,
        required=True,
        choices=["weight_loss", "weight_gain", "maintain"],
        help="Fitness goal",
    )
    parser.add_argument(
        "--diet",
        type=str,
        default="vegetarian",
        help="Dietary preference (vegetarian or non_vegetarian)",
    )
    parser.add_argument("--weight", type=float, default=None, help="Optional weight in kg")
    parser.add_argument("--height", type=float, default=None, help="Optional height in cm")
    return parser


def main() -> int:
    parser = build_arg_parser()
    args = parser.parse_args()

    if not (10.0 <= args.bmi <= 80.0):
        print(json.dumps({"status": "error", "message": "BMI must be between 10 and 80."}))
        return 1
    if not (10 <= args.age <= 100):
        print(json.dumps({"status": "error", "message": "Age must be between 10 and 100."}))
        return 1

    try:
        diet_pref = normalize_diet_preference(args.diet)
        plan = generate_diet_plan(
            bmi=args.bmi,
            age=args.age,
            gender=args.gender.lower(),
            activity=args.activity.lower(),
            goal=args.goal.lower(),
            diet_preference=diet_pref,
            weight_kg=args.weight,
            height_cm=args.height,
        )
        print(json.dumps(plan, indent=2, ensure_ascii=False))
        return 0
    except Exception as exc:
        print(json.dumps({"status": "error", "message": str(exc)}))
        return 1


if __name__ == "__main__":
    sys.exit(main())
