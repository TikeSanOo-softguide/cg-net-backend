<?php

use App\Support\PackageCardTemplateDesign;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_card_template_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_card_template_id')
                ->constrained('package_card_templates')
                ->cascadeOnDelete();
            $table->foreignId('cg_net_product_id')
                ->constrained('cg_net_products')
                ->cascadeOnDelete();
            $table->string('image_path')->nullable();
            $table->boolean('is_promo')->default(false);
            $table->timestamps();

            $table->unique(['package_card_template_id', 'cg_net_product_id']);
        });

        $templates = DB::table('package_card_templates')->get();

        foreach ($templates as $template) {
            if (! is_string($template->design)) {
                continue;
            }

            $design = json_decode($template->design, true);

            if (! is_array($design)) {
                continue;
            }

            $cardImages = is_array($design['cardImages'] ?? null) ? $design['cardImages'] : [];
            $promoProducts = is_array($design['promoProducts'] ?? null) ? $design['promoProducts'] : [];

            if ($cardImages === [] && $promoProducts === []) {
                continue;
            }

            $keys = array_unique(array_merge(array_keys($cardImages), array_values($promoProducts)));
            $productsByKey = $this->productsByKey($keys);
            $rows = [];
            $isHighlight = ($design['layout']['variant'] ?? 'classic') === 'highlight';

            if ($isHighlight) {
                foreach ($cardImages as $key => $value) {
                    if (! is_string($key) || ! isset($productsByKey[$key])) {
                        continue;
                    }

                    $path = PackageCardTemplateDesign::storagePathFromPublicValue($value);

                    if ($path !== '') {
                        $rows[$productsByKey[$key]] = [
                            'image_path' => $path,
                            'is_promo' => false,
                        ];
                    }
                }
            }

            foreach ($promoProducts as $key) {
                if (! is_string($key) || ! isset($productsByKey[$key])) {
                    continue;
                }

                $rows[$productsByKey[$key]] ??= ['image_path' => null, 'is_promo' => false];
                $rows[$productsByKey[$key]]['is_promo'] = true;
            }

            $now = now();

            foreach ($rows as $productId => $row) {
                DB::table('package_card_template_products')->insert([
                    'package_card_template_id' => $template->id,
                    'cg_net_product_id' => $productId,
                    'image_path' => $row['image_path'],
                    'is_promo' => $row['is_promo'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $design['cardImages'] = [];
            $design['promoProducts'] = [];

            DB::table('package_card_templates')
                ->where('id', $template->id)
                ->update(['design' => json_encode($design, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('package_card_template_products');
    }

    /**
     * @param  list<mixed>  $keys
     * @return array<string, int>
     */
    private function productsByKey(array $keys): array
    {
        $productIds = [];

        foreach ($keys as $key) {
            if (is_string($key) && preg_match('/^(cgNet|ftth|cg):(.+)$/', $key, $matches) === 1) {
                $productIds[] = $matches[2];
            }
        }

        if ($productIds === []) {
            return [];
        }

        $result = [];

        foreach (DB::table('cg_net_products')->whereIn('product_id', array_values(array_unique($productIds)))->get() as $product) {
            $catalog = match ($product->type) {
                'FTTH' => 'ftth',
                'CG', 'CG Router' => 'cg',
                default => 'cgNet',
            };

            $result[$catalog.':'.$product->product_id] = (int) $product->id;
        }

        return $result;
    }
};
