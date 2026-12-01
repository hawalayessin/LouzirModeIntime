<?php

beforeEach(function () {
    $this->loginAsAdmin();
});

it('returns no settings for an empty configuration search', function () {
    $this->getJson(route('admin.configuration.search'))
        ->assertOk()->assertExactJson(['data' => []]);
});

it('rejects malformed configuration searches', function () {
    $this->getJson(route('admin.configuration.search', ['query' => ['invalid']]))
        ->assertUnprocessable()->assertJsonValidationErrorFor('query');
});

it('rejects missing and unknown dashboard statistic types', function () {
    $this->getJson(route('admin.dashboard.stats'))->assertUnprocessable();
    $this->getJson(route('admin.dashboard.stats', ['type' => 'unknown']))->assertUnprocessable();
});

it('keeps valid dashboard statistics available', function () {
    $this->getJson(route('admin.dashboard.stats', ['type' => 'over-all']))
        ->assertOk()->assertJsonStructure(['statistics', 'date_range']);
});
