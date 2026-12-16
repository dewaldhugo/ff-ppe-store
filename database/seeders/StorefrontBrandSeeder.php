<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\StorefrontBrand;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Lunar\Models\Brand;

/**
 * The storefront's brand presentation: one tile per brand on /brands, with
 * the Lunar brands it covers, its logo (public/images/brands) and the tile
 * colour behind the logo (null is white). Safe to run again: it updates by
 * slug and only ever adds or moves members.
 *
 * Members are matched to Lunar brands by name, ignoring case, because Lunar
 * brands have no handle. A name that matches no Lunar brand is skipped, so
 * the seeder also runs on a database without every vendor brand.
 */
final class StorefrontBrandSeeder extends Seeder
{
    /**
     * Slug, name, Lunar brand names, logo path, logo background (hex without #).
     *
     * @var list<array{0: string, 1: string, 2: list<string>, 3: ?string, 4: ?string}>
     */
    private const array BRANDS = [
        ['maxguard', 'Maxguard', ['Maxguard'], null, null],
        ['safety-jogger', 'Safety Jogger', ['Safety Jogger', 'Safety Jogger AC/DC', 'Safety Jogger Mickey', 'Safety Jogger Adventure', 'Safety Workwear'], 'images/brands/safety-jogger.png', '2D2926'],
        ['oxypas', 'Oxypas', ['Oxypas'], 'images/brands/oxypas.png', null],
        ['tiger-grip', 'Tiger Grip', ['Tiger Grip'], null, null],
        ['gbs', 'GBS', ['GBS', 'GBS Med'], 'images/brands/gbs.png', '094FA4'],
        ['mirak', 'Mirak', ['Mirak'], 'images/brands/mirak.png', null],
        ['centek', 'Centek', ['Centek'], 'images/brands/centek.png', 'EB2326'],
        ['hi-tec', 'Hi-Tec', ['Hi-Tec'], 'images/brands/hi-tec.png', null],
        ['magnum', 'Magnum', ['Magnum'], 'images/brands/magnum.png', null],
        ['dr-martens', 'Dr Martens', ['Dr Martens'], 'images/brands/dr-martens.png', null],
        ['amblers', 'Amblers', ['Amblers', 'Amblers Safety'], 'images/brands/amblers.png', null],
        ['dikamar', 'Dikamar', ['Dikamar'], 'images/brands/dikamar.png', null],
        ['dasco', 'Dasco', ['Dasco'], null, null],
        ['cincasa', 'Cincasa', ['Cincasa'], 'images/brands/cincasa.png', null],
        ['group-five', 'Group Five', ['Group Five'], null, null],
        ['mitre', 'Mitre', ['Mitre'], 'images/brands/mitre.png', null],
        ['caterpillar', 'Caterpillar', ['Caterpillar'], 'images/brands/caterpillar.png', 'FFCD05'],
        ['dunlop', 'Dunlop', ['Dunlop'], 'images/brands/dunlop.png', null],
        ['cotswold', 'Cotswold', ['Cotswold'], 'images/brands/cotswold.png', null],
        ['yachtmaster', 'Yachtmaster', ['Yachtmaster'], null, null],
        ['celia-ruiz', 'Celia Ruiz', ['Celia Ruiz'], 'images/brands/celia-ruiz.png', null],
        ['fleet-foster', 'Fleet & Foster', ['Fleet & Foster'], 'images/brands/fleet-foster.png', null],
        ['glagla', 'Glagla', ['Glagla'], 'images/brands/glagla.png', null],
        ['surf', 'Surf', ['Surf'], 'images/brands/surf.png', null],
        ['divaz', 'Divaz', ['Divaz'], 'images/brands/divaz.png', null],
        ['cherry-blossom', 'Cherry Blossom', ['Cherry Blossom'], null, null],
        ['the-flexx', 'The Flexx', ['The Flexx'], 'images/brands/the-flexx.png', null],
        ['blundstone', 'Blundstone', ['Blundstone'], 'images/brands/blundstone.png', '002D72'],
        ['us-brass', 'US Brass', ['US Brass'], 'images/brands/us-brass.png', null],
        ['nora', 'Nora', ['Nora'], 'images/brands/nora.png', null],
        ['puma', 'Puma', ['Puma Safety', 'Puma Workwear'], 'images/brands/puma.png', null],
        ['stanley', 'Stanley', ['Stanley'], 'images/brands/stanley.png', 'FBD504'],
        ['grainger', 'Grainger', ['Grainger'], 'images/brands/grainger.png', null],
        ['skechers', 'Skechers', ['Skechers Workwear', 'Skechers Performance'], 'images/brands/skechers.png', null],
        ['riva', 'Riva', ['Riva'], 'images/brands/riva.png', null],
        ['fantasy', 'Fantasy', ['Fantasy'], 'images/brands/fantasy.png', null],
        ['albatros', 'Albatros', ['Albatros'], 'images/brands/albatros.png', null],
        ['steel-flex', 'Steel Flex', ['Steel Flex'], 'images/brands/steel-flex.png', null],
        ['timberland-pro', 'Timberland Pro', ['Timberland Pro'], 'images/brands/timberland-pro.png', null],
        ['shoes-for-crews', 'Shoes For Crews', ['Shoes For Crews'], 'images/brands/shoes-for-crews.png', null],
        ['sperry', 'Sperry', ['Sperry'], 'images/brands/sperry.png', null],
        ['the-clean-boot', 'The Clean Boot', ['The Clean Boot'], 'images/brands/the-clean-boot.png', null],
        ['fitflop', 'Fitflop', ['Fitflop'], 'images/brands/fitflop.png', null],
        ['dune', 'Dune', ['Dune'], 'images/brands/dune.png', null],
        ['boudavida', 'Boudavida', ['Boudavida'], null, null],
        ['hard-yakka', 'Hard Yakka', ['Hard Yakka'], 'images/brands/hard-yakka.png', 'EC1C24'],
        ['superga', 'Superga', ['Superga'], 'images/brands/superga.png', null],
        ['helly-hansen', 'Helly Hansen', ['Helly Hansen Workwear', 'Helly Hansen Sport'], 'images/brands/helly-hansen.png', 'C71620'],
        ['umbro', 'Umbro', ['Umbro'], 'images/brands/umbro.png', null],
        ['fento', 'Fento', ['Fento'], 'images/brands/fento.png', null],
        ['dickies', 'Dickies', ['Dickies'], 'images/brands/dickies.png', null],
        ['herschel-bags', 'Herschel Bags', ['Herschel Bags'], 'images/brands/herschel-bags.png', null],
        ['heydude', 'HEYDUDE', ['HEYDUDE'], 'images/brands/heydude.png', null],
        ['ted-baker', 'Ted Baker', ['Ted Baker', 'Ted Baker Sport'], 'images/brands/ted-baker.png', null],
        ['castore', 'Castore', ['Castore'], 'images/brands/castore.png', null],
        ['mascot', 'Mascot', ['Mascot'], 'images/brands/mascot.png', '000000'],
        ['all-saints', 'All Saints', ['All Saints'], 'images/brands/all-saints.png', null],
        ['jack-jones', 'Jack & Jones', ['Jack & Jones'], 'images/brands/jack-jones.png', null],
        ['juicy-couture', 'Juicy Couture', ['Juicy Couture'], 'images/brands/juicy-couture.png', null],
        ['vivienne-westwood', 'Vivienne Westwood', ['Vivienne Westwood'], 'images/brands/vivienne-westwood.png', null],
        ['only', 'ONLY', ['ONLY'], 'images/brands/only.png', null],
        ['columbia', 'Columbia', ['Columbia'], 'images/brands/columbia.png', null],
        ['hunter-safety', 'Hunter Safety', ['Hunter Safety'], 'images/brands/hunter-safety.png', null],
        ['u-power', 'U-Power', ['U-Power'], 'images/brands/u-power.png', null],
        ['karen-millen', 'Karen Millen', ['Karen Millen'], 'images/brands/karen-millen.png', null],
        ['reebok', 'Reebok', ['Reebok'], 'images/brands/reebok.png', null],
        ['florence-by-mills', 'Florence By Mills', ['Florence By Mills'], 'images/brands/florence-by-mills.png', null],
        ['aigle', 'Aigle', ['Aigle'], 'images/brands/aigle.png', null],
        ['bearpaw', 'Bearpaw', ['Bearpaw'], 'images/brands/bearpaw.png', null],
        ['cruyff-shoes', 'Cruyff Shoes', ['Cruyff Shoes'], 'images/brands/cruyff-shoes.png', null],
        ['zavetti-canada', 'Zavetti Canada', ['Zavetti Canada'], 'images/brands/zavetti-canada.png', null],
        ['dewalt', 'Dewalt', ['Dewalt'], 'images/brands/dewalt.png', null],
        ['3m', '3M', ['3M'], 'images/brands/3m.png', null],
        ['ansell', 'Ansell', ['Ansell'], 'images/brands/ansell.png', null],
        ['bekina', 'Bekina', ['Bekina'], 'images/brands/bekina.png', null],
        ['bolle', 'Bollé', ['Bollé'], 'images/brands/bolle.png', null],
        ['centurion', 'Centurion', ['Centurion'], 'images/brands/centurion.png', null],
        ['dirteeze', 'Dirteeze', ['Dirteeze'], 'images/brands/dirteeze.png', null],
        ['dupont', 'DuPont', ['DuPont'], 'images/brands/dupont.png', null],
        ['ergodyne', 'Ergodyne', ['Ergodyne'], 'images/brands/ergodyne.png', null],
        ['honeywell', 'Honeywell', ['Honeywell'], 'images/brands/honeywell.png', null],
        ['howard-leight', 'Howard Leight', ['Howard Leight'], 'images/brands/howard-leight.png', null],
        ['jcb', 'JCB', ['JCB'], 'images/brands/jcb.png', null],
        ['kask', 'Kask', ['Kask'], 'images/brands/kask.png', null],
        ['klever', 'Klever', ['Klever'], 'images/brands/klever.png', null],
        ['kratos', 'Kratos', ['Kratos'], 'images/brands/kratos.png', null],
        ['mecdex', 'Mecdex', ['Mecdex'], 'images/brands/mecdex.png', null],
        ['moldex', 'Moldex', ['Moldex'], 'images/brands/moldex.png', null],
        ['msa', 'MSA', ['MSA'], 'images/brands/msa.png', null],
        ['pacific-handy-cutter', 'Pacific Handy Cutter', ['Pacific Handy Cutter'], 'images/brands/pacific-handy-cutter.png', null],
        ['pureflo', 'PureFlo', ['PureFlo'], 'images/brands/pureflo.png', null],
        ['uvex', 'Uvex', ['Uvex'], 'images/brands/uvex.png', null],
        ['vital-id', 'Vital ID', ['Vital ID'], 'images/brands/vital-id.png', null],
        ['vivest', 'Vivest', ['Vivest'], 'images/brands/vivest.png', null],
        ['voom', 'Voom', ['Voom'], 'images/brands/voom.png', null],
        ['zoll', 'Zoll', ['Zoll'], 'images/brands/zoll.png', null],
        ['b-seen', 'B-Seen', ['B-Seen'], 'images/brands/b-seen.png', null],
        ['b-safe', 'B-Safe', ['B-Safe'], 'images/brands/b-safe.png', null],
        ['click-medical', 'Click Medical', ['Click Medical'], 'images/brands/click-medical.png', null],
        ['beeswift', 'Beeswift', ['Beeswift'], 'images/brands/beeswift.png', null],
        // The logo is the brand's full colour mark on its own charcoal background (supplied by the client), so it shows as a dark box.
        ['blackrock', 'Blackrock', ['Blackrock'], 'images/brands/blackrock.png', null],
        ['hydrowear', 'Hydrowear', ['Hydrowear'], 'images/brands/hydrowear.png', null],
        ['peltor', 'Peltor', ['Peltor'], 'images/brands/peltor.png', null],
        ['burnfree', 'BurnFree', ['BurnFree'], 'images/brands/burnfree.png', null],
        ['ledlenser', 'Ledlenser', ['Ledlenser'], 'images/brands/ledlenser.png', null],
        ['mapa', 'Mapa', ['Mapa'], 'images/brands/mapa.png', null],
        ['glovezilla', 'Glovezilla', ['Glovezilla'], 'images/brands/glovezilla.png', null],
        ['gojo', 'Gojo', ['Gojo'], 'images/brands/gojo.png', null],
        ['purell', 'Purell', ['Purell'], 'images/brands/purell.png', null],
        ['sioen', 'Sioen', ['Sioen'], 'images/brands/sioen.png', null],
        ['gentex', 'Gentex', ['Gentex'], 'images/brands/gentex.png', null],
        ['hexarmor', 'HexArmor', ['HexArmor'], 'images/brands/hexarmor.png', null],
        ['click', 'Click', ['Click'], 'images/brands/click.png', null],
        ['envirowear', 'Envirowear', ['Envirowear'], 'images/brands/envirowear.png', null],
        ['portwest', 'Portwest', ['Portwest'], 'images/brands/portwest.png', null],
    ];

    /**
     * Tiles that were folded into another tile; removed once their members
     * have moved, so a database seeded earlier loses the empty tile.
     *
     * @var list<string>
     */
    private const array RETIRED = ['safety-workwear'];

    public function run(): void
    {
        $brandIds = Brand::query()->get(['id', 'name'])
            ->mapWithKeys(fn (Brand $brand): array => [mb_strtolower(trim((string) $brand->name)) => $brand->id])
            ->all();

        DB::transaction(function () use ($brandIds): void {
            foreach (self::BRANDS as [$slug, $name, $members, $logo, $background]) {
                $brand = StorefrontBrand::query()->updateOrCreate(
                    ['slug' => $slug],
                    ['name' => $name, 'logo_path' => $logo, 'logo_background' => $background],
                );

                foreach ($members as $member) {
                    $id = $brandIds[mb_strtolower($member)] ?? null;

                    if ($id === null) {
                        continue;
                    }

                    DB::table('storefront_brand_members')->upsert(
                        [['storefront_brand_id' => $brand->id, 'brand_id' => $id]],
                        ['brand_id'],
                        ['storefront_brand_id'],
                    );
                }
            }

            StorefrontBrand::query()->whereIn('slug', self::RETIRED)->delete();
        });
    }
}
