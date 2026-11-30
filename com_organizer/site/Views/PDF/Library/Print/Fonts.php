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

    /** List of fonts used on form fields (fontname => fontKey) */
    protected array $annotationFonts = [];

    /** Current font configuration */
    protected array $currentFont = [];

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

    protected bool $fontSubsetting = true;

    protected array $footerFont = ['helvetica', '', 8];

    protected array $headerFont = [self::DEFAULT_FONT, '', 10];

    /**
     * Sets the current font used to print character strings.
     * @param string     $family
     * @param string     $style
     * @param float|null $size   points, default current
     * @param string     $file
     * @param mixed      $subset if true embed only a subset of the font (stores only the information related to the used characters); if false embed full font; if 'default' uses the default value set using setFontSubsetting(). This option is valid only for TrueTypeUnicode fonts. If you want to enable users to change the document, set this parameter to false. If you subset the font, the person who receives your PDF would need to have your same font in order to make changes to your PDF. The file size of the PDF would also be smaller because you are embedding only part of a font.
     * @param bool       $append appends the command to the document, defaults to true
     * @see    self::CORE_FONTS, AddFont(), self::FONT_STYLES, fontSize()
     */
    public function font(string $family, string $style = self::REGULAR, float|null $size = null, bool $append = true): void
    {
        $size = $size === null ? $this->fontSizePT : $size;
        $size = max($size, 0);

        // try to add font (if not already added)
        $font = $this->AddFont($family, $style);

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
     * Returns the first valid font family name from a (potentially) comma-separated list of fonts in a string.
     * @param string $fonts property string containing font family names
     * @return string
     */
    public function fontFamily(string $fonts = ''): string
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
            $font = preg_replace('/bold([I]?)$/', 'B\\1', $font);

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

/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////PROCESSED


    /**
     * Imports a TrueType, Type1, or core font and makes it available.
     * It is necessary to generate a font definition file first (read /fonts/utils/README.TXT).
     * The definition file (and the font file itself when embedding) must be present either in the fonts directory. If it could not be found, the error "Could not include font definition file" is generated.
     * @param string $family Font family. The name can be chosen arbitrarily. If it is a standard family name, it will override the corresponding font.
     * @param string $style  Font style. Possible values are (case insensitive):<ul><li>empty string: regular (default)</li><li>B: bold</li><li>I: italic</li><li>BI or IB: bold italic</li></ul>
     * @return array|false array containing the font data, or false in case of error.
     */
    public function AddFont(string $family, string $style = '')
    {

        $family = $family ?: $this->fontFamily;
        $subset = $this->fontSubsetting;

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

        $ucStyle = strtoupper($style);
        $style   = '';

        $this->underline   = str_contains($ucStyle, self::UNDERLINE);
        $this->lineThrough = str_contains($ucStyle, self::LINE_THROUGH);
        $this->overline    = str_contains($ucStyle, self::OVERLINE);

        if (str_contains($ucStyle, self::BOLD)) {
            $style .= 'B';
        }
        if (str_contains($ucStyle, self::ITALIC)) {
            $style .= 'I';
        }

        $bistyle   = $style;
        $fontKey   = $family . $style;
        $fontStyle = $style . ($this->underline ? 'U' : '') . ($this->lineThrough ? 'D' : '') . ($this->overline ? 'O' : '');
        $fontdata  = ['fontKey' => $fontKey, 'family' => $family, 'style' => $fontStyle];
        // check if the font has been already added
        $fontBuffer = $this->fontBuffer($fontKey);
        if ($fontBuffer = $this->fontBuffer($fontKey)) {
            if ($this->inXObject) {
                // we are inside an XObject template
                $this->xObjects[$this->xObjectID]['fonts'][$fontKey] = $fontBuffer['i'];
            }
            return $fontdata;
        }
        // get specified font directory (if any)
        $fontdir = false;
        if (!empty($fontFile)) {
            $fontdir = dirname($fontFile);
            if (empty($fontdir) or ($fontdir == '.')) {
                $fontdir = '';
            }
            else {
                $fontdir .= '/';
            }
        }
        // true when the font style variation is missing
        $missing_style = false;
        $fontFile      = self::FONT_PATH . $family . strtolower($style) . '.php';
        // include font file
        if (!empty($fontFile) and (@file_exists($fontFile))) {
            $type            = null;
            $name            = null;
            $settings        = null;
            $ut              = null;
            $characterWidths = null;
            $defaultWidth    = null;
            $ctg             = null;
            $diff            = null;
            include($fontFile);
        }
        else {
            Application::error(412, "Could not include font definition file: $family");
        }

        $characterWidths = $characterWidths ?? [];
        $settings        = $settings ?? [];
        $defaultWidth    = $defaultWidth ?? 600;
        $ut              = 50;

        ++$this->fontCount;
        $name   = self::CORE_FONTS[$fontKey];
        $subset = false;

        // create artificial font style variations if missing (only works with non-embedded fonts)
        if (($type != 'core') and $missing_style) {
            // style variations
            $styles = ['' => '', 'B' => ',Bold', 'I' => ',Italic', 'BI' => ',BoldItalic'];
            $name   .= $styles[$bistyle];
            // artificial bold
            if (strpos($bistyle, 'B') !== false) {
                if (isset($desc['StemV'])) {
                    // from normal to bold
                    $desc['StemV'] = round($desc['StemV'] * 1.75);
                }
                else {
                    // bold
                    $desc['StemV'] = 123;
                }
            }
            // artificial italic
            if (strpos($bistyle, 'I') !== false) {
                if (isset($desc['ItalicAngle'])) {
                    $desc['ItalicAngle'] -= 11;
                }
                else {
                    $desc['ItalicAngle'] = -11;
                }
                if (isset($desc['Flags'])) {
                    $desc['Flags'] |= 64; //bit 7
                }
                else {
                    $desc['Flags'] = 64;
                }
            }
        }

        $this->fontBuffer(
            $fontKey,
            [
                'fontKey'          => $fontKey,
                'i'                => $this->fontCount,
                'type'             => $type,
                'name'             => $name,
                'settings'         => $settings,
                // Something to do with lines
                'ut'               => $ut,
                'characterWidths'  => $characterWidths,
                'defaultWidth'     => $defaultWidth,
                'subset'           => $subset,
                'subsetCharacters' => array_fill(0, 255, true)
            ]
        );
        if ($this->inXObject) {
            // we are inside an XObject template
            $this->xObjects[$this->xObjectID]['fonts'][$fontKey] = $this->fontCount;
        }
        if (isset($diff) and (!empty($diff))) {
            //Search existing encodings
            $d  = 0;
            $nb = count($this->encodingDeltas);
            for ($i = 1; $i <= $nb; ++$i) {
                if ($this->encodingDeltas[$i] == $diff) {
                    $d = $i;
                    break;
                }
            }
            if ($d == 0) {
                $d                        = $nb + 1;
                $this->encodingDeltas[$d] = $diff;
            }
            $this->fontSubBuffer($fontKey, 'diff', $d);
        }
        return $fontdata;
    }

    /**
     * Output fonts.
     * @author Nicola Asuni
     */
    protected function appendFonts(): void
    {
        foreach ($this->encodingDeltas as $diff) {
            $this->appendObject();
            $this->append("<< /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [$diff] >>\nendobj");
        }
        $nf = $this->objectNumber;
        foreach ($this->fontKeys as $k) {
            //Font objects
            $font = $this->fontBuffer($k);
            $type = $font['type'];
            $name = $font['name'];
            if ($type == 'core') {
                // standard core font
                $out = $this->objectCommand($this->fontObjectIDs[$k]) . "\n";
                $out .= '<</Type /Font';
                $out .= ' /Subtype /Type1';
                $out .= ' /BaseFont /' . $name;
                $out .= ' /Name /F' . $font['i'];
                if ((strtolower($name) != 'symbol') and (strtolower($name) != 'zapfdingbats')) {
                    $out .= ' /Encoding /WinAnsiEncoding';
                }
                if ($k == 'helvetica') {
                    // add default font for annotations
                    $this->annotationFonts[$k] = $font['i'];
                }
                $out .= ' >>';
                $out .= "\n" . 'endobj';
                $this->append($out);
            }
            else {
                // additional types
                $mtd = '_put' . strtolower($type);
                if (!method_exists($this, $mtd)) {
                    $this->Error('Unsupported font type: ' . $type);
                }
                $this->$mtd($font);
            }
        }
    }


    /**
     * Default monospace font.
     */
    protected $default_monospaced_font = 'courier';


///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////UNPROCESSED


    /**
     * Return fonts path
     * @return string
     * @public static
     */
    public static function _getfontpath()
    {
        if (!defined('K_PATH_FONTS') and is_dir($fdir = realpath(dirname(__FILE__) . '/../fonts'))) {
            if (substr($fdir, -1) != '/') {
                $fdir .= '/';
            }
            define('K_PATH_FONTS', $fdir);
        }
        return defined('K_PATH_FONTS') ? K_PATH_FONTS : '';
    }

    /**
     * Outputs font widths
     * @param array $font      font data
     * @param int   $cidoffset offset for CID values
     * @return string PDF command string for font widths
     * @author Nicola Asuni
     */
    public static function _putfontwidths($font, $cidoffset = 0)
    {
        ksort($font['characterWidths']);
        $rangeid   = 0;
        $range     = [];
        $prevcid   = -2;
        $prevwidth = -1;
        $interval  = false;
        // for each character
        foreach ($font['characterWidths'] as $cid => $width) {
            $cid -= $cidoffset;
            if ($font['subset'] and (!isset($font['subsetCharacters'][$cid]))) {
                // ignore the unused characters (font subsetting)
                continue;
            }
            if ($width != $font['defaultWidth']) {
                if ($cid == ($prevcid + 1)) {
                    // consecutive CID
                    if ($width == $prevwidth) {
                        if ($width == $range[$rangeid][0]) {
                            $range[$rangeid][] = $width;
                        }
                        else {
                            array_pop($range[$rangeid]);
                            // new range
                            $rangeid           = $prevcid;
                            $range[$rangeid]   = [];
                            $range[$rangeid][] = $prevwidth;
                            $range[$rangeid][] = $width;
                        }
                        $interval                    = true;
                        $range[$rangeid]['interval'] = true;
                    }
                    else {
                        if ($interval) {
                            // new range
                            $rangeid           = $cid;
                            $range[$rangeid]   = [];
                            $range[$rangeid][] = $width;
                        }
                        else {
                            $range[$rangeid][] = $width;
                        }
                        $interval = false;
                    }
                }
                else {
                    // new range
                    $rangeid           = $cid;
                    $range[$rangeid]   = [];
                    $range[$rangeid][] = $width;
                    $interval          = false;
                }
                $prevcid   = $cid;
                $prevwidth = $width;
            }
        }
        // optimize ranges
        $prevk   = -1;
        $nextk   = -1;
        $prevint = false;
        foreach ($range as $k => $ws) {
            $cws = count($ws);
            if (($k == $nextk) and (!$prevint) and ((!isset($ws['interval'])) or ($cws < 4))) {
                if (isset($range[$k]['interval'])) {
                    unset($range[$k]['interval']);
                }
                $range[$prevk] = array_merge($range[$prevk], $range[$k]);
                unset($range[$k]);
            }
            else {
                $prevk = $k;
            }
            $nextk = $k + $cws;
            if (isset($ws['interval'])) {
                if ($cws > 3) {
                    $prevint = true;
                }
                else {
                    $prevint = false;
                }
                if (isset($range[$k]['interval'])) {
                    unset($range[$k]['interval']);
                }
                --$nextk;
            }
            else {
                $prevint = false;
            }
        }
        // output data
        $w = '';
        foreach ($range as $k => $ws) {
            if (count(array_count_values($ws)) == 1) {
                // interval mode is more compact
                $w .= ' ' . $k . ' ' . ($k + count($ws) - 1) . ' ' . $ws[0];
            }
            else {
                // range mode
                $w .= ' ' . $k . ' [ ' . implode(' ', $ws) . ' ]';
            }
        }
        return '/W [' . $w . ' ]';
    }

    /**
     * Convert a relative font measure into absolute value.
     * @param int $s Font measure.
     * @return float Absolute measure.
     */
    public function getAbsFontMeasure($s)
    {
        return ($s * $this->fontSize / 1000);
    }

    /**
     * Return the font ascent value.
     * @param string $font  font name
     * @param string $style font style
     * @param float  $size  The size (in points)
     * @return int font ascent
     * @author Nicola Asuni
     */
    public function getFontAscent($font, $style = '', $size = 0)
    {
        $fontdata = $this->AddFont($font, $style);
        $fontinfo = $this->fontBuffer($fontdata['fontKey']);
        if (isset($fontinfo['settings']['Ascent']) and ($fontinfo['settings']['Ascent'] > 0)) {
            $ascent = ($fontinfo['settings']['Ascent'] * $size / 1000);
        }
        else {
            $ascent = 1.219 * 0.76 * $size;
        }
        return ($ascent / $this->factor);
    }

    /**
     * Returns the bounding box of the current font in user units.
     * @return array
     */
    public function getFontBBox()
    {
        $fbbox = [];
        if (isset($this->currentFont['settings']['FontBBox'])) {
            $tmpbbox = explode(' ', substr($this->currentFont['settings']['FontBBox'], 1, -1));
            $fbbox   = array_map([$this, 'getAbsFontMeasure'], $tmpbbox);
        }
        else {
            // Find max width
            if (isset($this->currentFont['settings']['MaxWidth'])) {
                $maxw = $this->getAbsFontMeasure(intval($this->currentFont['settings']['MaxWidth']));
            }
            else {
                $maxw = 0;
                if (isset($this->currentFont['settings']['MissingWidth'])) {
                    $maxw = max($maxw, $this->currentFont['settings']['MissingWidth']);
                }
                if (isset($this->currentFont['settings']['AvgWidth'])) {
                    $maxw = max($maxw, $this->currentFont['settings']['AvgWidth']);
                }
                if (isset($this->currentFont['defaultWidth'])) {
                    $maxw = max($maxw, $this->currentFont['defaultWidth']);
                }
                foreach ($this->currentFont['characterWidths'] as $w) {
                    $maxw = max($maxw, $w);
                }
                if ($maxw == 0) {
                    $maxw = 600;
                }
                $maxw = $this->getAbsFontMeasure($maxw);
            }
            $fbbox = array(0, (0 - $this->fontDescent), $maxw, $this->fontAscent);
        }
        return $fbbox;
    }

    /**
     * Return the font descent value
     * @param string $font  font name
     * @param string $style font style
     * @param float  $size  The size (in points)
     * @return int font descent
     * @author Nicola Asuni
     */
    public function getFontDescent($font, $style = '', $size = 0)
    {
        $fontdata = $this->AddFont($font, $style);
        $fontinfo = $this->fontBuffer($fontdata['fontKey']);
        if (isset($fontinfo['settings']['Descent']) and ($fontinfo['settings']['Descent'] <= 0)) {
            $descent = (-$fontinfo['settings']['Descent'] * $size / 1000);
        }
        else {
            $descent = (1.219 * 0.24 * $size);
        }
        return ($descent / $this->factor);
    }

    /**
     * Returns the current font family name.
     * @return string current font family name
     */
    public function getFontFamily()
    {
        return $this->fontFamily;
    }

    /**
     * Return the default option for font subsetting.
     * @return bool default font subsetting state.
     * @author Nicola Asuni
     */
    public function getFontSubsetting()
    {
        return $this->fontSubsetting;
    }

    /**
     * Return font full path
     * @param string $file    Font file name.
     * @param string $fontdir Font directory (set to false fto search on default directories)
     * @return string Font full path or empty string
     * @author Nicola Asuni
     * @since  6.0.025
     * @public static
     */
    public static function getFontFullPath($file, $fontdir = false)
    {
        $fontfile = '';
        // search files on various directories
        if (($fontdir !== false) and @TCPDF_STATIC::file_exists($fontdir . $file)) {
            $fontfile = $fontdir . $file;
        }
        elseif (@TCPDF_STATIC::file_exists(self::_getfontpath() . $file)) {
            $fontfile = self::_getfontpath() . $file;
        }
        elseif (@TCPDF_STATIC::file_exists($file)) {
            $fontfile = $file;
        }
        return $fontfile;
    }

    /**
     * Enable or disable default option for font subsetting.
     * @param bool $enable if true enable font subsetting by default.
     * @author Nicola Asuni
     */
    public function setFontSubsetting($enable = true)
    {
        $this->fontSubsetting = $enable ? true : false;
    }

    /**
     * Update the CIDToGIDMap string with a new value.
     * @param string $map CIDToGIDMap.
     * @param int    $cid CID value.
     * @param int    $gid GID value.
     * @return string CIDToGIDMap.
     * @author Nicola Asuni
     * @since  5.9.123 (2011-09-29)
     * @public static
     */
    public static function updateCIDtoGIDmap($map, $cid, $gid)
    {
        if (($cid >= 0) and ($cid <= 0xFFFF) and ($gid >= 0)) {
            if ($gid > 0xFFFF) {
                $gid -= 0x10000;
            }
            $map[($cid * 2)]       = chr($gid >> 8);
            $map[(($cid * 2) + 1)] = chr($gid & 0xFF);
        }
        return $map;
    }
}