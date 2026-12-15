<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class HomepageResponsiveCssTest extends TestCase
{
    private string $css;

    protected function setUp(): void
    {
        parent::setUp();

        $this->css = file_get_contents(__DIR__.'/../../public/css/custom/app.css');
    }

    public function testLocalNewsUsesAResponsiveCardGridWithoutTheOldSidebar(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.local-news-grid\s*\{[^}]*display:\s*grid;[^}]*grid-template-columns:\s*repeat\(3, minmax\(0, 1fr\)\);/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*1199\.98px\)\s*\{\s*\.local-news-grid\s*\{[^}]*grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\);/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.local-news-grid\s*\{\s*grid-template-columns:\s*1fr;/s',
            $this->css
        );
        $this->assertStringNotContainsString('local-news-column', $this->css);
        $this->assertStringNotContainsString('front-page-primary-area', $this->css);
        $this->assertMatchesRegularExpression(
            '/\.local-news-grid--text\s*\{[^}]*margin-top:\s*16px;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.local-news-card--text\s*\{[^}]*box-shadow:\s*none;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.local-news-card--text\s*\{[^}]*height:\s*100%;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.local-news-card h3\s*\{[^}]*-webkit-line-clamp:\s*3;/s',
            $this->css
        );
        $this->assertStringNotContainsString('local-news-card-image--missing', $this->css);
    }

    public function testTestActionsHaveTheirOwnSemanticColour(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.front-page-btn--test\s*\{[^}]*--front-page-btn-bg:\s*#5b6f35;[^}]*--front-page-btn-color:\s*#fff;/s',
            $this->css
        );
    }

    public function testFootballActionsHaveOneAccessibleSharedColour(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.front-page-btn--football,\s*\.front-page-btn--handball\s*\{[^}]*--front-page-btn-bg:\s*#176b46;[^}]*--front-page-btn-color:\s*#fff;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.front-page-btn--football:hover,\s*\.front-page-btn--football:focus,\s*\.front-page-btn--handball:hover,\s*\.front-page-btn--handball:focus\s*\{[^}]*--front-page-btn-bg:\s*#125436;/s',
            $this->css
        );
    }

    public function testFootballTvButtonKeepsItsTitleBadgeAndSubtitleOnSeparateCenteredLines(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.front-page-btn--football,\s*\.front-page-btn--handball\s*\{[^}]*flex-direction:\s*column;[^}]*gap:\s*4px;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.front-page-btn--football\s+\.front-page-btn-title\s*\{[^}]*align-items:\s*center;[^}]*display:\s*inline-flex;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.front-page-btn--football\s+small,\s*\.front-page-btn--handball\s+small\s*\{[^}]*display:\s*block;[^}]*margin-top:\s*\.45rem;[^}]*text-align:\s*center;/s',
            $this->css
        );
    }

    public function testPrisonColumnsRemainResponsiveWithoutChangingDesktopLayout(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.prison-actions\s*\{[^}]*grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\);/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.front-page-grid,\s*\.prison-actions,\s*\.local-news-grid\s*\{\s*grid-template-columns:\s*1fr;/s',
            $this->css
        );
    }

    public function testTaskWheelUsesTheOpenDesktopColumnAndStacksBeforeSharedActionsOnMobile(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.prison-actions--with-task-wheel\s+\.front-page-btn--task-wheel\s*\{[^}]*align-self:\s*center;[^}]*margin:\s*0\s+auto;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.prison-actions--with-task-wheel\s*\{[^}]*gap:\s*8px;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.prison-actions--with-task-wheel\s*\+\s*\.shared-actions\s*\{[^}]*margin-top:\s*8px;/s',
            $this->css
        );
    }

    public function testPastimesAreAnExplicitFullWidthRowWithTheirOwnResponsiveGrid(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.front-page-grid__pastimes\s*\{[^}]*display:\s*grid;[^}]*grid-column:\s*1\s*\/\s*-1;[^}]*grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\);/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.front-page-grid__pastimes\s*\{[^}]*grid-column:\s*auto;[^}]*grid-template-columns:\s*1fr;/s',
            $this->css
        );
    }

    public function testPodcastRecommendationUsesSideBySideLayoutOnLargeScreensAndStacksOnMobile(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.podcast-recommendation-card\s*\{[^}]*display:\s*flex;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.podcast-recommendation-card__image\s*\{[^}]*align-self:\s*center;[^}]*height:\s*var\(--podcast-cover-size\);[^}]*object-fit:\s*contain;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.podcast-recommendation-card\s*\{\s*flex-direction:\s*column;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.podcast-recommendation-card__links\s*\{[^}]*display:\s*flex;[^}]*flex-wrap:\s*wrap;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.podcast-recommendation-card__links\s*\{\s*flex-direction:\s*column;/s',
            $this->css
        );
    }

    public function testDateFieldsCanWrapInsideTheMobileViewport(): void
    {
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.front-page-date-item\s*\{[^}]*max-width:\s*100%;[^}]*overflow-wrap:\s*anywhere;[^}]*white-space:\s*normal;/s',
            $this->css
        );
    }

    public function testSeasonalArtStaysBehindContentAndIsHiddenOnSmallScreens(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.front-page-theme-art\s*\{[^}]*pointer-events:\s*none;[^}]*position:\s*fixed;[^}]*z-index:\s*0;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/\.front-page-theme\s+\.container\s*\{[^}]*position:\s*relative;[^}]*z-index:\s*1;/s',
            $this->css
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*767\.98px\).*?\.front-page-theme-art\s*\{\s*display:\s*none;/s',
            $this->css
        );
    }
}
