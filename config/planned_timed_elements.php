<?php

/* Register each configuration-based timed element used on the public site. */
return [
    ['start' => 'activities.published_at', 'days_config' => 'timed_visibility.new_badge_days', 'name' => 'Spillforslag', 'element' => 'Nyhet-merket'],
    ['start' => 'tidsfordriv.published_at', 'days_config' => 'timed_visibility.new_badge_days', 'name' => 'Tidsfordriv', 'element' => 'Nyhet-merket'],
    ['start' => 'weekly_football_tv.published_at', 'days_config' => 'timed_visibility.new_badge_days', 'name' => 'Fotball på TV', 'element' => 'Nyhet-merket'],
    ['start' => 'podcast_recommendation.published_at', 'days_config' => 'timed_visibility.podcast_recommendation_days', 'name' => 'Anbefalt podkast', 'element' => 'Anbefalingen'],
    ['start' => 'nations_league_badge.starts_at', 'days_config' => 'nations_league_badge.duration_days', 'name' => 'Nations League på sportssiden', 'element' => 'Nyhet-merket'],
    ['start' => 'trust_recommendation.starts_at', 'days_config' => 'trust_recommendation.duration_days', 'name' => 'Tillit er beredskap på forsiden til alle tre fengslene', 'element' => 'Anbefalingen'],
];
