<?php

/*
 * Prepares a disposable database for wardrobe.cjs: a test administrator, an unsold piece, a piece with
 * options and drawn stand-in figures (not Louzir photos). Refuses any database whose name does not end in "_test".
 *
 *   DB_DATABASE=louzir_wardrobe_test php tests/browser/wardrobe-fixture.php
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Webkul\Faker\Helpers\Product as ProductFaker;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, "Disposable database required.\n");
    exit(1);
}

DB::table('admins')->where('id', DB::table('admins')->min('id'))->update([
    'email' => 'wardrobe@example.com', 'password' => bcrypt('wardrobe-test-123'), 'status' => 1, 'two_factor_enabled' => 0,
]);
DB::table('core_config')->where('code', 'like', 'general.louzir_home.%')->whereIn('code', [
    'general.louzir_home.wardrobe.wardrobe-outfits', 'general.louzir_home.hero.hero-version', 'general.louzir_home.hero.hero-order',
])->delete();

$ids = DB::table('products')->where('sku', 'like', 'LOUZIR-DEMO-%')->orderBy('id')->pluck('id')->all();
DB::table('product_inventories')->where('product_id', $ids[7])->update(['qty' => 0]);
DB::table('product_inventory_indices')->where('product_id', $ids[7])->update(['qty' => 0]);

$configurable = (new ProductFaker([
    'attribute_value' => ['status' => ['boolean_value' => true], 'visible_individually' => ['boolean_value' => true], 'price' => ['float_value' => 74.5], 'name' => ['text_value' => 'Peignoir à options']],
]))->getConfigurableProductFactory()->create();
$configurable->channels()->syncWithoutDetaching([1]);
DB::table('product_flat')->where('product_id', $configurable->id)->update(['name' => 'Peignoir à options', 'status' => 1, 'visible_individually' => 1]);
$name = DB::table('attributes')->where('code', 'name')->value('id');
DB::table('product_attribute_values')->updateOrInsert(
    ['product_id' => $configurable->id, 'attribute_id' => $name, 'locale' => 'fr'],
    ['text_value' => 'Peignoir à options', 'unique_id' => 'fr|'.$configurable->id.'|'.$name],
);

$directory = storage_path('framework/testing/wardrobe');
@mkdir($directory, 0777, true);

$draw = function (string $file, array $top, array $bottom, bool $robe) use ($directory) {
    $image = imagecreatetruecolor(1800, 3200);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    $skin = imagecolorallocate($image, 214, 170, 142);
    $hair = imagecolorallocate($image, 62, 42, 34);
    $upper = imagecolorallocate($image, ...$top);
    $lower = imagecolorallocate($image, ...$bottom);
    $shape = fn (array $points, int $color) => imagefilledpolygon($image, $points, $color);

    imagefilledellipse($image, 900, 330, 430, 520, $hair);
    $shape([700, 330, 1100, 330, 1160, 760, 640, 760], $hair);
    imagefilledellipse($image, 900, 350, 310, 400, $skin);
    $shape([830, 500, 970, 500, 980, 660, 820, 660], $skin);
    $shape([600, 700, 820, 640, 980, 640, 1200, 700, 1140, 1180, 1100, 1300, 1190, 1640, 610, 1640, 700, 1300, 660, 1180], $skin);
    $shape([600, 700, 690, 720, 600, 1250, 560, 1720, 470, 1720, 500, 1250], $skin);
    $shape([1200, 700, 1110, 720, 1200, 1250, 1240, 1720, 1330, 1720, 1300, 1250], $skin);
    $shape([620, 1600, 890, 1600, 860, 2350, 840, 3020, 700, 3020, 690, 2350], $skin);
    $shape([910, 1600, 1180, 1600, 1110, 2350, 1100, 3020, 960, 3020, 940, 2350], $skin);
    imagefilledellipse($image, 770, 3040, 210, 110, $skin);
    imagefilledellipse($image, 1030, 3040, 210, 110, $skin);
    $shape([650, 780, 730, 660, 780, 800, 900, 880, 1020, 800, 1070, 660, 1150, 780, 1130, 1060, 900, 1120, 670, 1060], $upper);
    $shape([625, 1500, 1175, 1500, 1200, 1660, 980, 1900, 900, 1960, 820, 1900, 600, 1660], $lower);
    if ($robe) {
        $shape([560, 690, 800, 650, 720, 1300, 700, 2650, 430, 2650, 500, 1300], $lower);
        $shape([1240, 690, 1000, 650, 1080, 1300, 1100, 2650, 1370, 2650, 1300, 1300], $lower);
    }

    $small = imagecreatetruecolor(900, 1600);
    imagealphablending($small, false);
    imagesavealpha($small, true);
    imagecopyresampled($small, $image, 0, 0, 0, 0, 900, 1600, 1800, 3200);
    imagepng($small, $directory.'/'.$file);
};

$draw('marine.png', [30, 42, 82], [30, 42, 82], true);
$draw('rose.png', [190, 120, 124], [190, 120, 124], false);
$draw('ecru.png', [240, 232, 218], [226, 214, 194], true);
$draw('entree.png', [168, 150, 138], [168, 150, 138], false);
imagejpeg(imagecreatetruecolor(1600, 900), $directory.'/paysage.jpg');
imagepng(imagecreatetruecolor(1600, 900), $directory.'/paysage.png');

echo json_encode(['configurable' => $configurable->id, 'variant' => $configurable->variants()->value('id'), 'products' => $ids, 'images' => $directory]), PHP_EOL;
