# OV25 Catalog Images for Magento 2

Add a fabric once and show it on every eligible configurable sofa. Magento stores OV25 product, fabric and leg SKUs. During server-side rendering, the module resolves the selected combination into five image sizes. The included warmer requests every size before a shopper needs it.

This reference module targets Magento Open Source 2.4.8-p5, PHP templates and a Varnish full-page cache. It includes a native Admin form, a fabric CSV importer, a collection and a product-page template. The optional sample catalogue uses existing public OV25 cutouts for three sofas.

For a screenshot walkthrough of the Admin form, saved options, product gallery and page warmer, see the [Magento integration guide](https://docs.orbital.vision/docs/developer/magento).

## Run the example

Use a disposable Magento store with PHP 8.3 or 8.4, a working search engine and a page cache. Python 3.10 or later runs the warmer. The example uses Magento CatalogInventory for stock.

1. Extract or clone the example. Set the path below to its directory. Run the remaining commands from the Magento root.

    ~~~sh
    example=/absolute/path/to/magento2-catalog-images
    mkdir -p app/code/Ov25/ImageResolver
    cp -R "$example/src/." app/code/Ov25/ImageResolver/
    php bin/magento module:enable Ov25_ImageResolver
    php bin/magento setup:upgrade
    ~~~

2. On an empty sandbox catalogue, install the sample data. This creates Nori, Nell and Neve, the Brick reference fabric and two Nori leg finishes. It sets the resolver account to **arlo-and-jacob**.

    ~~~sh
    php "$example/examples/seed.php"
    php bin/magento indexer:reindex
    php bin/magento cache:clean
    ~~~

3. Open **Catalog → Add a fabric**. Enter **Chambray · Ochre** and **ChamOch**. Choose **Chambray · Brick** as the reference, leave the price adjustment at **0**, then choose **Add a fabric**. This one save creates the shared option, records its OV25 SKU and links the sellable sofa variations.

   For a batch, expand **Import fabrics from CSV** on the same page and upload one row per fabric. The equivalent example row is below.

    ~~~csv
    fabric_name,fabric_sku,reference_fabric_sku,price_adjustment
    Chambray · Ochre,ChamOch,ChamBrick,0
    ~~~

4. Open **/ov25catalog/collection/index/** on the storefront. Select **Chambray · Ochre**. All three sofas should appear. Nori has two leg finishes, so the first save creates four simple products. Submitting the same fabric again keeps all four existing variations and their prices.

5. Run the warmer against the collection through Varnish. Replace the example host with your own. Use **--watch** to repeat after a 30-second pause between passes.

    ~~~sh
    python3 "$example/examples/warm.py" \
      'https://shop.example/ov25catalog/collection/index/' \
      --manifest /tmp/ov25-warm.json
    ~~~

    A completed report lists every page, both page-cache responses, the widths discovered in the HTML and the bytes downloaded for each unique URL. The second page response must return **X-Magento-Cache-Debug: HIT**. Enable that header in staging or adapt the check to your edge diagnostics.

## Trace an image request

1. Magento looks up the selected configurable child. For Nori in Ochre with natural oak legs, its OV25 segments are **Nori-LrgSofa**, **ChamOch** and **NatNon**.
2. PHP sends a HEAD request to the [public SKU resolver](https://images.orbital.vision/arlo-and-jacob/Nori-LrgSofa~ChamOch~NatNon.webp?match=sku&w=400). It reads the CDN asset path from the redirect.
3. PHP emits the image **src**, **srcset**, **sizes** and full-size link in the initial HTML. The five **/rs/** URLs request 250, 400, 720, 1080 and 1450 pixels. The browser can select its width with JavaScript disabled.
4. Saving a fabric updates the affected stock and price indexes and purges tagged pages. A warmer GET to a cold page triggers SSR. The warmer follows product, fabric and leg links, reads the declared image URLs and downloads every distinct resize. A warm page-cache hit serves the stored HTML directly.
5. The worker reuses successful downloads for up to one hour, capped by the remaining advertised cache lifetime. Failed downloads leave the pass incomplete. Visitors can reach the storefront while warming runs.

## Add a 3D view to the gallery

In **Stores → Configuration → Catalog → OV25 Images → 3D gallery**, enter the account’s browser-visible **Product Configurator Access** key in **Storefront embed key**. Choose **Save Config**. The key’s account needs to recognise the same product, fabric and leg SKUs used for the cutout. Leaving this field empty gives shoppers a photo-only gallery.

Opening a product starts one OV25 iframe behind the photo. It loads the model and applies the selected fabric and leg even while the shopper stays on **Photo**. Choose **View in 3D** to reveal the prepared scene. If it is still loading, a spinner appears in the centre of the gallery until the selected variation is ready.

Fabric and leg links still point to Magento pages. JavaScript fetches the selected page’s server-rendered photo, price and basket fields. It finds the matching SKUs in the iframe’s **CONFIGURATOR_STATE**, then sends **SELECT_SELECTION** with the option, group and selection IDs. Switching between Photo and 3D, changing variations and using Back or Forward all reuse that iframe on the product page. The page warmer continues to fetch HTML and image sizes. The iframe enables **progressive=1** and **adaptive=1**. Once 3D is visible, the configurator keeps the current camera view and applies its material transition for the device. In Photo, the gallery keeps the current cutout on screen until the replacement image has decoded.

## Find the code

| Responsibility | Entry point |
| --- | --- |
| Build a SKU request and read the CDN redirect | [SkuImageResolver.php](src/Model/SkuImageResolver.php) |
| Build the width URLs and HTML srcset | [ResponsiveImage.php](src/Model/ResponsiveImage.php) |
| Select a sellable child and its fabric or leg | [CatalogueVariants.php](src/Model/CatalogueVariants.php) |
| Render the image in Magento | [product.phtml](src/view/frontend/templates/product.phtml) |
| Switch gallery views and apply a server-rendered variation | [product-gallery.js](src/view/frontend/web/js/product-gallery.js) |
| Mount the configurator and select its fabric and legs by SKU | [product-scene.js](src/view/frontend/web/js/product-scene.js) |
| Read one fabric per CSV row | [FabricCsv.php](src/Model/Import/FabricCsv.php) |
| Commit a fabric rollout, reindex and purge | [FabricRollout.php](src/Model/FabricRollout.php) |
| Find or create the Magento fabric option and store its SKU | [FabricOptions.php](src/Model/FabricOptions.php) |
| Decide which children are missing | [VariationPlanner.php](src/Model/Import/VariationPlanner.php) |
| Create and link simple products | [VariationWriter.php](src/Model/Import/VariationWriter.php) |
| Crawl pages, fetch images and verify cache hits | [warm.py](examples/warm.py) |

## Connect an existing store

- Set **Stores → Configuration → Catalog → OV25 Images → Image resolver → OV25 account slug**. Use the first path segment from the account’s public image URL.
- Set **OV25 product SKU** in the configurable parent’s **OV25 Imagery** attribute group. Set **Default OV25 leg SKU (if rendered)** on sofas with a leg axis.
- The example expects the global configurable attribute **fabric** and optionally **feet**. For existing catalogue imagery, map existing fabrics and legs under **Stores → Configuration → Catalog → OV25 Images → Shared option SKUs**. The **Add a fabric** form can use any existing Magento fabric as its reference. CSV imports identify the reference by its mapped OV25 SKU. New fabric mappings are saved automatically. Give the merchant the **Add fabrics across sofas** role permission.
- Keep the retailer’s product CSV importer. A new sofa needs a linked reference-fabric variation before the fabric import can include it. Reapply the fabric CSV after adding eligible sofas.
- The sample builds child SKUs from the parent order SKU, fabric SKU and optional leg SKU. New children inherit the reference base price plus the adjustment, tax class, weight and websites. They use made-to-order availability with quantity tracking off. Adapt these rules to the retailer’s order and inventory systems before rollout.
- Mapped configurable products use the example product layout. The collection has a dedicated route. A custom theme or headless storefront can use the resolver with its own rendering and cache invalidation.

## Delivery and limits

The fabric importer runs synchronously and commits each fabric separately. If a later row fails, correct it and reimport. Plan background processing for a larger catalogue. The public resolver can return fallback imagery for an incomplete combination. Confirm cutout coverage in OV25 when introducing a fabric. If a redirect is temporarily unavailable, the storefront emits width-specific SKU resolver links and the warmer reports an incomplete pass.

For Fastly, preserve the fabric and leg query parameters in the page cache key, connect the library purge to the delivery service, and use the cache diagnostics available on that service. Direct CDN asset URLs remain in cached HTML until expiry or invalidation. Purge affected pages when replacing a cutout behind an unchanged SKU. Image warming reaches the CDN location serving the worker.
