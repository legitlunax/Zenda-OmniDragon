<?php
/** Reviewed public frames. Decoration slot is explicit; never infer from class names.
 * Native fields, quality slots, semantic alerts, cells and rows are not frames.
 */
declare(strict_types=1);
return [
    'panel'=>[
        'before'=>'.mu-frame-panel,.page-content,.panel,.card,.panel-news,.mu-account-panel,.mu-register-card,.mu-vip-container,.mu-warehouse-container,.mu-market-hero,.mu-listing-panel,.mu-panel-sidebar,.mu-exc-panel,.mu-history-card,.mu-modal-content,.modal-content,.exchange-dialog,.exchange-management,.armory-card,.armory-attributes,.armory-records,.gb-home-card,.gb-community,.zauth,.dg-card,.dg-guide,.ev-hero,.guide-tabs-container,.nr-table-shell,.nr-nav,.nr-guild-directory,.nr-guild-panel,.nr-guild-welcome,.nr-guild-how,.pr-card,.pp-stats-card,.wg-card,.wg-chat-window,.ma-panel,.commerce-summary,.commerce-history,.commerce-vote-history,.commerce-checkout-detail,.workshop-panel,.workshop-hero,.workshop-warehouse-grid,.lottery-card,.lottery-history,.visitor-panel,.zf-brand,.zf nav,.zf-bottom',
        'after'=>'.pp-identity-card,.pr-achievements,.mu-usercp-card,.gb-events-card',
    ],
    'card'=>[
        'before'=>'.mu-frame-card,.character-action,.character-summary,.cp-market-listing,.cp-market-sell-editor,.cp-market-sell-guide,.cp-market-activity,.cp-service-menu,.cp-services-empty,.mu-character-card,.mu-item-card,.mu-card-private,.mu-card-quality,.mu-exc-cat-card,.mu-market-empty,.mu-purchase-summary,.mu-payout-box,.mu-usercp-requirements,.exchange-card,.gb-news-story,.gb-system-card,.gb-ranking-card,.gb-new-player,.gb-welcome-online,.ev-card,.evento-item,.dg-empty,.nr-index-card,.nr-rank,.nr-champion,.nr-honor-card,.nr-honor-character,.hof-first,.pr-achievement,.wg-empty,.wg-message,.ma-action,.ma-primary-action,.ma-character,.ma-wallet,.commerce-wallet,.commerce-site,.commerce-summary-selection,.commerce-cta,.commerce-discount,.craft-recipe,.workshop-recipe-card,.workshop-recipe-open,.workshop-item-card,.workshop-stage-empty,.ws-exc-card,.ws-package-card,.social-card,.social-open,.social-copy,.social-claim,.cs-card,.cs-reward,.zi-card,.zi-mix-group,.zf-discord',
        'after'=>'.commerce-product-inner',
    ],
    'control'=>[
        'before'=>'.mu-frame-control,.btn:not(.btn-danger):not(.btn-success):not(.btn-warning):not(.btn-info):not(.cp-market-withdraw),.muex-btn:not(.muex-btn-logout),.mu-usercp-btn,.btn-sidebar-primary,.zauth-submit,.zauth-control,.gb-login-control,.gb-login-submit,.mu-color-picker,.mu-saved-controls button,.muex-lang-toggle,.muex-hamburger,.muex-extras-toggle,.pagination>li>a,.pagination>li>span,.exchange-tabs>a,.cp-service-link,.ucp-hub-nav>a,.wg-tabs>button,.commerce-vote-tabs>button,.workshop-tab,.workshop-recipe-open-btn,.social-claim-btn',
        'after'=>'.server-switch-btn',
    ],
    'menu'=>[
        'before'=>'.dropdown-menu,.muex-lang-menu,.muex-overflow-menu,.muex-extras-menu',
        'after'=>'',
    ],
];