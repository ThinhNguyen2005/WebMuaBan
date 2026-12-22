<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../Models/admin/ThemeModel.php';

class AdminThemeRenderer {
    private $themeModel;
    
    public function __construct() {
        $this->themeModel = new ThemeModel();
    }

    private function sanitizeCssColor(string $value, string $fallback): string {
        $trimmed = trim($value);
        if (preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)|hsla?\(\s*\d{1,3}\s*,\s*\d{1,3}%\s*,\s*\d{1,3}%(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)|[a-zA-Z]{3,20})$/', $trimmed)) {
            return $trimmed;
        }
        return $fallback;
    }

    public function renderThemeStyles() {
        try {
            $settings = $this->themeModel->getAllThemeSettings();
            $activeEvent = $this->themeModel->getActiveEvent();
        } catch (Exception $e) {
            error_log("AdminThemeRenderer error: " . $e->getMessage());
            $settings = [];
            $activeEvent = null;
        }
        
        $primaryColor = $settings['primary_color']['value'] ?? '#4f46e5';
        $secondaryColor = $settings['secondary_color']['value'] ?? '#7c3aed';
        $accentColor = $settings['accent_color']['value'] ?? '#10b981';
        $backgroundColor = $settings['background_color']['value'] ?? '#ffffff';
        $textColor = $settings['text_color']['value'] ?? '#1f2937';
        $sidebarBg = $settings['sidebar_bg']['value'] ?? '#ffffff';
        $headerBg = $settings['header_bg']['value'] ?? '#ffffff';
        
        if ($activeEvent && isset($activeEvent['theme_config'])) {
            $eventConfig = json_decode($activeEvent['theme_config'], true);
            if ($eventConfig) {
                $primaryColor = $eventConfig['primary_color'] ?? $primaryColor;
                $secondaryColor = $eventConfig['secondary_color'] ?? $secondaryColor;
                $accentColor = $eventConfig['accent_color'] ?? $accentColor;
            }
        }
        
        $primaryColor = $this->sanitizeCssColor((string) $primaryColor, '#4f46e5');
        $secondaryColor = $this->sanitizeCssColor((string) $secondaryColor, '#7c3aed');
        $accentColor = $this->sanitizeCssColor((string) $accentColor, '#10b981');
        $backgroundColor = $this->sanitizeCssColor((string) $backgroundColor, '#ffffff');
        $textColor = $this->sanitizeCssColor((string) $textColor, '#1f2937');
        $sidebarBg = $this->sanitizeCssColor((string) $sidebarBg, '#ffffff');
        $headerBg = $this->sanitizeCssColor((string) $headerBg, '#ffffff');

        echo "<style id='admin-theme-styles'>";
        echo ":root {";
        echo "  --admin-primary: {$primaryColor};";
        echo "  --admin-secondary: {$secondaryColor};";
        echo "  --admin-accent: {$accentColor};";
        echo "  --admin-bg: {$backgroundColor};";
        echo "  --admin-text: {$textColor};";
        echo "  --admin-sidebar-bg: {$sidebarBg};";
        echo "  --admin-header-bg: {$headerBg};";
        echo "}";
        
        echo ".admin-theme-primary { background-color: var(--admin-primary) !important; }";
        echo ".admin-theme-secondary { background-color: var(--admin-secondary) !important; }";
        echo ".admin-theme-accent { background-color: var(--admin-accent) !important; }";
        echo ".admin-theme-text { color: var(--admin-text) !important; }";
        
        echo "</style>";
    }

}

