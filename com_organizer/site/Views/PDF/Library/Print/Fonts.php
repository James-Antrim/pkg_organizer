<?php
/**
 * @package     Organizer
 * @extension   com_organizer
 * @author      James Antrim, <james.antrim@nm.thm.de>
 * @copyright   2026 TH Mittelhessen
 * @license     GNU GPL v.3
 * @link        www.thm.de
 * @see         PDF (http://www.tcpdf.org) => Nicola Asuni
 * @see         FPDF (http://www.fpdf.org) => Olivier Plathey
 */

namespace THM\Organizer\Views\PDF\Library\Print;

use THM\Organizer\Adapters\Application;

/** Unicode data and font methods. */
trait Fonts
{
#region //////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////DONE
    /** List of fonts used on form fields (fontname => fontKey) */
    protected array $annotationFonts = [];

    /** Current font configuration */
    protected array $currentFont = [];

    protected string $defaultMonospaceFont = self::COURIER;

    /** Current font ascent (distance between font top and baseline) */
    protected float $fontAscent;

    protected int $fontCount = 0;

    /** Current font descent (distance between font bottom and baseline) */
    protected float $fontDescent;

    /** Current font family.*/
    protected string $fontFamily = self::DEFAULT_FONT;

    /** Redundant? array of font names */
    protected array $fontKeys = [];

    /** List of available fonts on filesystem. */
    protected array $fontList = [];

    protected array $fontObjectIDs = [];

    /** Array of used fonts. */
    protected array $fonts = [];

    /** Current font size in user configured units.*/
    protected float $fontSize;

    /** Current font size in points.*/
    protected float $fontSizePT = 12;

    /** Increases or decreases the space between characters in a text by the specified amount (tracking). */
    protected float $fontSpacing = 0;

    /** Percentage of character stretching. */
    protected float $fontStretching = 100;

    /** Current font style.*/
    protected string $fontStyle = '';

    protected array $footerFont = ['helvetica', '', 8];

    protected array $headerFont = [self::DEFAULT_FONT, '', 10];

    /**
     * Convert a relative font measure into absolute value.
     * @param int $relativeMeasure
     * @return float
     */
    public function absoluteFontMeasure(int $relativeMeasure): float
    {
        return $relativeMeasure * $this->fontSize / 1000;
    }

    /**
     * Imports a core font and makes it available.
     * @param string $family
     * @param string $style
     * @return array
     * @see self::FONT_STYLES
     */
    public function addFont(string $family, string $style = ''): array
    {
        $family = $family ?: $this->fontFamily;

        // Move implicit styles to $style
        if (str_ends_with($family, strtolower(self::ITALIC))) {
            $style  .= self::ITALIC;
            $family = substr($family, 0, -1);
        }

        if (str_ends_with($family, strtolower(self::BOLD))) {
            $style  .= self::BOLD;
            $family = substr($family, 0, -1);
        }

        $family = strtolower($family);
        if ($family === 'symbol' or $family === 'zapfdingbats') {
            $style = '';
        }

        $style = strtoupper($style);

        $this->underline   = str_contains($style, self::UNDERLINE);
        $this->lineThrough = str_contains($style, self::LINE_THROUGH);
        $this->overline    = str_contains($style, self::OVERLINE);

        $fontKey = $family;
        if (str_contains($style, self::BOLD)) {
            $fontKey .= 'B';
        }
        if (str_contains($style, self::ITALIC)) {
            $fontKey .= 'I';
        }

        $return = ['fontKey' => $fontKey, 'family' => $family, 'style' => $style];

        if ($fontBuffer = $this->fontBuffer($fontKey)) {
            if ($this->inXObject) {
                $this->xObjects[$this->xObjectID]['fonts'][$fontKey] = $fontBuffer['i'];
            }
            return $return;
        }

        $fontFile = self::FONT_PATH . strtolower($fontKey) . '.php';
        // include font file
        if (!empty($fontFile) and (@file_exists($fontFile))) {
            $settings        = null;
            $characterWidths = null;
            $defaultWidth    = null;
            include($fontFile);
        }
        else {
            Application::error(412, "Could not include font definition file: $family");
        }

        ++$this->fontCount;

        $this->fontBuffer(
            $fontKey,
            [
                'fontKey'          => $fontKey,
                'i'                => $this->fontCount,
                'type'             => 'core',
                'name'             => self::CORE_FONTS[$fontKey],
                'settings'         => $settings ?? [],
                // Something to do with lines
                'ut'               => 50,
                'characterWidths'  => $characterWidths ?? [],
                'defaultWidth'     => $defaultWidth ?? 600,
                'subsetCharacters' => array_fill(0, 255, true)
            ]
        );

        if ($this->inXObject) {
            $this->xObjects[$this->xObjectID]['fonts'][$fontKey] = $this->fontCount;
        }

        return $return;
    }

    /** Append fonts. */
    protected function appendFonts(): void
    {
        foreach ($this->encodingDeltas as $diff) {
            $this->appendObject();
            $this->append("<< /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [$diff] >>\nendobj");
        }
        foreach ($this->fontKeys as $k) {
            //Font objects
            $font = $this->fontBuffer($k);

            // standard core font
            $out = $this->objectCommand($this->fontObjectIDs[$k]) . "\n";
            $out .= '<</Type /Font';
            $out .= ' /Subtype /Type1';
            $out .= ' /BaseFont /' . $font['name'];
            $out .= ' /Name /F' . $font['i'];

            $name = strtolower($font['name']);
            if ($name !== self::SYMBOL and $name !== self::ZAPFDINGBATS) {
                $out .= ' /Encoding /WinAnsiEncoding';
            }

            // Add default font for annotations
            if ($k === self::HELVETICA) {
                $this->annotationFonts[$k] = $font['i'];
            }

            $out .= ' >>';
            $out .= "\n" . 'endobj';
            $this->append($out);
        }
    }

    /**
     * Sets the current font used to print character strings.
     * @param string     $family
     * @param string     $style
     * @param float|null $size   points, default current
     * @param bool       $append appends the command to the document, defaults to true
     * @see    self::CORE_FONTS, addFont(), self::FONT_STYLES, fontSize()
     */
    public function font(string $family, string $style = self::REGULAR, float|null $size = null, bool $append = true): void
    {
        $size = $size === null ? $this->fontSizePT : $size;
        $size = max($size, 0);
        $font = $this->addFont($family, $style);

        $this->fontFamily = $font['family'];
        $this->fontStyle  = $font['style'];

        if (isset($this->currentFont['fontKey']) and isset($this->currentFont['subsetCharacters'])) {
            // save subset chars of the previous font
            $this->fontSubBuffer($this->currentFont['fontKey'], 'subsetCharacters', $this->currentFont['subsetCharacters']);
        }

        $this->currentFont = $this->fontBuffer($font['fontKey']);
        $this->fontSize($size, $append);
    }

    /**
     * Return the font ascent value.
     * @param string $name
     * @param string $style
     * @param float  $size (points)
     * @return float
     */
    public function fontAscent(string $name, string $style = '', float $size = 0): float
    {
        $keys   = $this->addFont($name, $style);
        $buffer = $this->fontBuffer($keys['fontKey']);
        $ascent = $buffer['settings']['Descent'] ?? false;
        $ascent = ($ascent and $ascent > 0) ? $ascent * $size / 1000 : 1.219 * 0.76 * $size;

        return ($ascent / $this->factor);
    }

    /**
     * Getter / setter for font buffer content
     * @param string     $font font key
     * @param array|null $data font data
     * @return array|false
     */
    protected function fontBuffer(string $font, array|null $data = null): array|false
    {
        if (!is_null($data)) {
            $this->fonts[$font] = $data;

            if (!in_array($font, $this->fontKeys)) {
                $this->fontKeys[] = $font;

                // store object ID for current font
                ++$this->objectNumber;
                $this->fontObjectIDs[$font] = $this->objectNumber;
                $this->fontSubBuffer($font, 'n', $this->objectNumber);
            }
        }

        return $this->fonts[$font] ?? false;
    }

    /**
     * Return the font descent value.
     * @param string $name
     * @param string $style
     * @param float  $size (points)
     * @return float
     */
    public function fontDescent(string $name, string $style = '', float $size = 0): float
    {
        $keys    = $this->addFont($name, $style);
        $buffer  = $this->fontBuffer($keys['fontKey']);
        $descent = $buffer['settings']['Descent'] ?? false;
        $descent = ($descent and $descent <= 0) ? -$descent * $size / 1000 : 1.219 * 0.24 * $size;

        return ($descent / $this->factor);
    }

    /**
     * Returns the current font family name.
     * @return string
     */
    public function fontFamily(): string
    {
        return $this->fontFamily;
    }

    /**
     * Returns the first valid font family name from a (potentially) comma-separated list of fonts in a string.
     * @param string $fonts property string containing font family names
     * @return string
     */
    public function fontFamilyFromString(string $fonts = ''): string
    {
        // Remove spaces and symbols
        $fonts = preg_replace('/[^a-z0-9_,]/', '', strtolower($fonts));

        // Separate potential multiple font declarations
        $fonts = explode(',', $fonts);

        foreach ($fonts as $font) {

            // Replace font variations
            $font = preg_replace('/regular$/', '', $font);
            $font = preg_replace('/italic$/', 'I', $font);
            $font = preg_replace('/oblique$/', 'I', $font);
            $font = preg_replace('/bold(I?)$/', 'B\\1', $font);

            // Replace common family names and core fonts
            $pattern     = ['/^serif|^cursive|^fantasy|^timesnewroman/', '/^sansserif/', '/^monospace/'];
            $replacement = ['times', 'helvetica', 'courier'];

            $font = preg_replace($pattern, $replacement, $font);

            // Stop on first valid font
            if (in_array(strtolower($font), $this->fontList) or in_array($font, $this->fontKeys)) {
                return $font;
            }
        }

        return $this->currentFont['fontKey'];
    }

    /**
     * Convert a string containing font size and unit or measure to user's units or points.
     * @param string $fontSize
     * @param float  $referenceValue (points)
     * @param string $unit
     * @param bool   $points         true if return value should be in points
     * @return float
     * @see self::WEB_UNITS
     */
    public function fontSizeToUnits(string $fontSize, float $referenceValue = 1, string $unit = self::PIXEL, bool $points = false): float
    {
        $unit  = in_array($unit, self::WEB_UNITS) ? $unit : self::PIXEL;
        $value = 0;

        if (is_numeric($fontSize)) {
            $value = (float) $fontSize;
        }
        elseif (preg_match('/([0-9.\-+]+) ?([a-z%]+)?/', $fontSize, $matches)) {
            $value = (float) $matches[1];
            if (isset($matches[2]) and in_array($matches[2], self::WEB_UNITS)) {
                $unit = $matches[2];
            }
        }

        $k = $points ? 1 : $this->factor;
        return match ($unit) {
            self::PERCENT => ($value * $referenceValue) / 100,
            self::ELEMENT => $value * $referenceValue,
            self::RELATIVE_X => $value * ($referenceValue / 2),
            self::INCH => ($value * self::DPI) / $k,
            self::CENTIMETER => ($value / 2.54 * self::DPI) / $k,
            self::MILLIMETER => ($value / 25.4 * self::DPI) / $k,
            self::PICA => ($value * 12) / $k,
            self::POINT => $value / $k,
            self::PIXEL => $points ? $this->pixelsToUnits($value) * $this->factor : $this->pixelsToUnits($value),
            default => 0,
        };
    }

    /**
     * Set font sub-buffer content
     * @param string    $font font key
     * @param string    $key  font sub-key
     * @param array|int $data font data
     */
    protected function fontSubBuffer(string $font, string $key, array|int $data): void
    {
        if (!isset($this->fonts[$font])) {
            $this->fontBuffer($font, []);
        }

        $this->fonts[$font][$key] = $data;
    }

    /**
     * Getter / setter for the footer font, mostly to ensure the correct configuration type.
     * @param array $fontConfiguration basic font parameters: [string family, array|string style, float size]
     * @return array
     */
    public function footerFont(array $fontConfiguration = []): array
    {
        if ($fontConfiguration) {
            $this->footerFont = $fontConfiguration;
        }

        return $this->footerFont;
    }

    /**
     * Getter / setter for the header font, mostly to ensure the correct configuration type.
     * @param array $fontConfiguration basic font parameters: [string family, array|string style, float size]
     * @return array
     */
    public function headerFont(array $fontConfiguration = []): array
    {
        if ($fontConfiguration) {
            $this->headerFont = $fontConfiguration;
        }

        return $this->headerFont;
    }

    /**
     * Getter / setter for the font size, returns the font size value in user units.
     * @param float|null $size   (points)
     * @param bool       $append whether to append the font size command
     * @return float
     */
    public function fontSize(float|null $size = null, bool $append = true): float
    {
        if (is_float($size)) {
            $this->fontSize   = $size / $this->factor;
            $this->fontSizePT = $size;

            // calculate some font metrics
            if (isset($this->currentFont['settings']['FontBBox'])) {
                $bbox   = explode(' ', substr($this->currentFont['settings']['FontBBox'], 1, -1));
                $height = ((intval($bbox[3]) - intval($bbox[1])) * $size / 1000);
            }
            else {
                $height = $size * 1.219;
            }

            $ascent = $descent = 0;
            if (isset($this->currentFont['settings']['Ascent']) and ($this->currentFont['settings']['Ascent'] > 0)) {
                $ascent = ($this->currentFont['settings']['Ascent'] * $size / 1000);
            }

            if (isset($this->currentFont['settings']['Descent']) and ($this->currentFont['settings']['Descent'] <= 0)) {
                $descent = (-$this->currentFont['settings']['Descent'] * $size / 1000);
            }

            if (empty($ascent) and empty($descent)) {
                // core font
                $ascent  = 0.76 * $height;
                $descent = $height - $ascent;
            }
            elseif (empty($ascent)) {
                $ascent = $height - $descent;
            }
            elseif (empty($descent)) {
                $descent = $height - $ascent;
            }

            $this->fontAscent  = $ascent / $this->factor;
            $this->fontDescent = $descent / $this->factor;

            if ($append and $this->page > 0 and isset($this->currentFont['i']) and $this->state === self::READY) {
                $this->append(sprintf('BT /F%d %F Tf ET', $this->currentFont['i'], $this->fontSizePT));
            }
        }

        return $this->fontSize;
    }

    /**
     * Returns the current font size in points.
     * @return float
     */
    public function fontSizePT(): float
    {
        return $this->fontSizePT;
    }

    /**
     * Returns the current font style.
     * @return string current font style
     */
    public function fontStyle(): string
    {
        return $this->fontStyle;
    }

    /** Fills the $fontList with available fonts. */
    protected function populateFonts(): void
    {
        if (($fonts = opendir(self::FONT_PATH)) !== false) {
            while (($file = readdir($fonts)) !== false) {
                if (str_ends_with($file, '.php')) {
                    $this->fontList[] = strtolower(basename($file, '.php'));
                }
            }
            closedir($fonts);
        }
    }

#endregion
#region ////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////UNUSED

    /**
     * Returns the bounding box of the current font in user units.
     * @return array
     */
    public function fontBoundingBox(): array
    {
        $settings = $this->currentFont['settings'];
        if (isset($settings['FontBBox'])) {
            $bBox = explode(' ', substr($settings['FontBBox'], 1, -1));

            return array_map([$this, 'absoluteFontMeasure'], $bBox);
        }

        // Find max width
        if (isset($settings['MaxWidth'])) {
            $maxWidth = $this->absoluteFontMeasure(intval($settings['MaxWidth']));
        }
        else {
            $maxWidth = 0;
            if (isset($settings['MissingWidth'])) {
                $maxWidth = max($maxWidth, $settings['MissingWidth']);
            }
            if (isset($settings['AvgWidth'])) {
                $maxWidth = max($maxWidth, $settings['AvgWidth']);
            }
            if (isset($this->currentFont['defaultWidth'])) {
                $maxWidth = max($maxWidth, $this->currentFont['defaultWidth']);
            }
            foreach ($this->currentFont['characterWidths'] as $width) {
                $maxWidth = max($maxWidth, $width);
            }
            if (!$maxWidth) {
                $maxWidth = 600;
            }
            $maxWidth = $this->absoluteFontMeasure($maxWidth);
        }

        return array(0, (0 - $this->fontDescent), $maxWidth, $this->fontAscent);
    }

#endregion
#region ///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////UNPROCESSED
#endregion
}