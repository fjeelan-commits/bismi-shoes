<?php

// Minimal .xlsx reader for cell values and embedded pictures.
// Reads the zip container directly, so the PHP zip extension is not needed.

class XlsxReader {
    const MAX_ENTRY = 67108864;
    const MAX_TOTAL = 268435456;
    const EMU_PER_POINT = 12700;

    private $data;
    private $entries = array();
    private $inflated = 0;
    private $cache = array();
    private $strings = null;
    private $sheets = array();

    public function __construct($path) {
        $this->data = (string) @file_get_contents($path);
        $this->readDirectory();
        $workbook = $this->xml("xl/workbook.xml");
        $rels = $this->rels("xl/workbook.xml");
        foreach ($this->find($workbook, "sheet") as $sheet) {
            $rid = $this->relAttr($sheet, "id");
            if (isset($rels[$rid]) && substr($rels[$rid]["type"], -10) === "/worksheet") {
                $this->sheets[] = array("name" => $sheet->getAttribute("name"), "path" => $rels[$rid]["target"]);
            }
        }
    }

    public function sheets() {
        return $this->sheets;
    }

    private function fail($message = "This file is not a valid Excel (.xlsx) workbook") {
        throw new RuntimeException($message);
    }

    private function readDirectory() {
        $length = strlen($this->data);
        if ($length < 22 || substr($this->data, 0, 4) !== "PK\x03\x04") {
            $this->fail();
        }
        $tailStart = max(0, $length - 65557);
        $pos = strrpos(substr($this->data, $tailStart), "PK\x05\x06");
        if ($pos === false) {
            $this->fail();
        }
        $end = $tailStart + $pos;
        if ($end + 22 > $length) {
            $this->fail();
        }
        $head = unpack("vcount/Vsize/Voffset", substr($this->data, $end + 10, 10));
        $at = $head["offset"];
        for ($i = 0; $i < $head["count"]; $i++) {
            if ($at + 46 > $end || substr($this->data, $at, 4) !== "PK\x01\x02") {
                $this->fail();
            }
            $h = unpack("vflags/vmethod", substr($this->data, $at + 8, 4));
            $s = unpack("Vcrc/Vpacked/Vsize/vname/vextra/vcomment", substr($this->data, $at + 16, 18));
            $l = unpack("Vlocal", substr($this->data, $at + 42, 4));
            $name = ltrim(str_replace("\\", "/", substr($this->data, $at + 46, $s["name"])), "/");
            $this->entries[strtolower($name)] = array_merge($h, $s, $l);
            $at += 46 + $s["name"] + $s["extra"] + $s["comment"];
        }
    }

    private function has($name) {
        return isset($this->entries[strtolower($name)]);
    }

    private function read($name) {
        $key = strtolower($name);
        if (!isset($this->entries[$key])) {
            $this->fail();
        }
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $e = $this->entries[$key];
        $this->inflated += $e["size"];
        if ($e["size"] > self::MAX_ENTRY || $this->inflated > self::MAX_TOTAL) {
            $this->fail("This workbook is too large to import");
        }
        if (($e["flags"] & 1) || substr($this->data, $e["local"], 4) !== "PK\x03\x04") {
            $this->fail();
        }
        if ($e["size"] === 0) {
            return "";
        }
        $l = unpack("vname/vextra", substr($this->data, $e["local"] + 26, 4));
        $raw = substr($this->data, $e["local"] + 30 + $l["name"] + $l["extra"], $e["packed"]);
        if ($e["method"] === 0) {
            $out = $raw;
        } elseif ($e["method"] === 8) {
            $out = @gzinflate($raw, $e["size"]);
        } else {
            $out = false;
        }
        if ($out === false || strlen($out) !== $e["size"]) {
            $this->fail("This workbook is damaged and could not be read");
        }
        $this->cache[$key] = $out;
        return $out;
    }

    private function xml($name) {
        $text = $this->read($name);
        if (stripos($text, "<!DOCTYPE") !== false) {
            $this->fail();
        }
        $doc = new DOMDocument();
        if ($text === "" || !@$doc->loadXML($text, LIBXML_NONET)) {
            $this->fail();
        }
        return $doc->documentElement;
    }

    private function find($node, $tag) {
        return $node->getElementsByTagNameNS("*", $tag);
    }

    private function child($node, $tag) {
        foreach ($node->childNodes as $c) {
            if ($c instanceof DOMElement && $c->localName === $tag) {
                return $c;
            }
        }
        return null;
    }

    private function relAttr($node, $name) {
        foreach ($node->attributes as $attr) {
            if ($attr->localName === $name && $attr->namespaceURI) {
                return $attr->value;
            }
        }
        return "";
    }

    private function rels($part) {
        $dir = dirname($part);
        $dir = $dir === "." ? "" : $dir . "/";
        $file = $dir . "_rels/" . basename($part) . ".rels";
        $out = array();
        if (!$this->has($file)) {
            return $out;
        }
        foreach ($this->find($this->xml($file), "Relationship") as $rel) {
            if ($rel->getAttribute("TargetMode") === "External") {
                continue;
            }
            $target = rawurldecode(str_replace("\\", "/", $rel->getAttribute("Target")));
            $joined = isset($target[0]) && $target[0] === "/" ? $target : $dir . $target;
            $parts = array();
            foreach (explode("/", $joined) as $seg) {
                if ($seg === "..") {
                    array_pop($parts);
                } elseif ($seg !== "" && $seg !== ".") {
                    $parts[] = $seg;
                }
            }
            $out[$rel->getAttribute("Id")] = array("type" => $rel->getAttribute("Type"), "target" => implode("/", $parts));
        }
        return $out;
    }

    private function richText($node) {
        $text = "";
        foreach ($this->find($node, "t") as $t) {
            if ($t->parentNode->localName !== "rPh") {
                $text .= $t->textContent;
            }
        }
        return $text;
    }

    private function strings() {
        if ($this->strings === null) {
            $this->strings = array();
            $path = "xl/sharedStrings.xml";
            foreach ($this->rels("xl/workbook.xml") as $rel) {
                if (substr($rel["type"], -14) === "/sharedStrings") {
                    $path = $rel["target"];
                }
            }
            if ($this->has($path)) {
                foreach ($this->find($this->xml($path), "si") as $si) {
                    $this->strings[] = $this->richText($si);
                }
            }
        }
        return $this->strings;
    }

    private static function column($ref) {
        $letters = strtoupper(rtrim($ref, "0123456789"));
        $n = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }
        return $n - 1;
    }

    // Excel stores long numbers with float noise and sometimes in exponent form.
    private static function number($raw) {
        if (!is_numeric($raw)) {
            return $raw;
        }
        $value = (float) $raw;
        if (floor($value) == $value && abs($value) < 1e15) {
            return sprintf("%.0f", $value);
        }
        $text = sprintf("%.10F", $value);
        return rtrim(rtrim($text, "0"), ".");
    }

    // Returns array("rows" => [row => [col => text]], "heights" => [row => emu], "defaultHeight" => emu).
    // Rows are 1-based, columns 0-based.
    public function readSheet($path) {
        $root = $this->xml($path);
        $strings = $this->strings();
        $format = $this->child($root, "sheetFormatPr");
        $default = $format && $format->getAttribute("defaultRowHeight") !== "" ? (float) $format->getAttribute("defaultRowHeight") : 15.0;
        $rows = array();
        $heights = array();
        $r = 0;
        $sheetData = $this->child($root, "sheetData");
        if ($sheetData) {
            for ($row = $sheetData->firstChild; $row; $row = $row->nextSibling) {
                if (!$row instanceof DOMElement) {
                    continue;
                }
                $r = $row->hasAttribute("r") ? (int) $row->getAttribute("r") : $r + 1;
                $hidden = $row->getAttribute("hidden");
                if ($hidden === "1" || $hidden === "true") {
                    $heights[$r] = 0.0;
                } elseif ($row->hasAttribute("ht")) {
                    $heights[$r] = (float) $row->getAttribute("ht") * self::EMU_PER_POINT;
                }
                $c = -1;
                $cells = array();
                for ($cell = $row->firstChild; $cell; $cell = $cell->nextSibling) {
                    if (!$cell instanceof DOMElement) {
                        continue;
                    }
                    $c = $cell->hasAttribute("r") ? self::column($cell->getAttribute("r")) : $c + 1;
                    $type = $cell->getAttribute("t");
                    if ($type === "inlineStr") {
                        $is = $this->child($cell, "is");
                        $value = $is ? $this->richText($is) : "";
                    } else {
                        $v = $this->child($cell, "v");
                        if (!$v) {
                            continue;
                        }
                        $value = $v->textContent;
                        if ($type === "s") {
                            $value = isset($strings[(int) $value]) ? $strings[(int) $value] : "";
                        } elseif ($type === "" || $type === "n") {
                            $value = self::number($value);
                        }
                    }
                    $value = trim(preg_replace("/^[\s\x{A0}]+|[\s\x{A0}]+$/u", "", $value) ?? $value);
                    if ($value !== "") {
                        $cells[$c] = $value;
                    }
                }
                if ($cells) {
                    $rows[$r] = $cells;
                }
            }
        }
        return array("path" => $path, "rows" => $rows, "heights" => $heights, "defaultHeight" => max(1, $default) * self::EMU_PER_POINT);
    }

    private function rowHeight($sheet, $row) {
        return isset($sheet["heights"][$row]) ? $sheet["heights"][$row] : $sheet["defaultHeight"];
    }

    public function media($path) {
        return $this->has($path) ? $this->read($path) : "";
    }

    // Pictures in stacking order (last is on top): array(row, col, path).
    // The row is the one holding the picture's vertical centre.
    public function pictures($sheet, $fromRow, $toRow) {
        $out = array();
        foreach ($this->rels($sheet["path"]) as $rel) {
            if (substr($rel["type"], -8) !== "/drawing" || !$this->has($rel["target"])) {
                continue;
            }
            $root = $this->xml($rel["target"]);
            $media = $this->rels($rel["target"]);
            foreach ($root->childNodes as $anchor) {
                if (!$anchor instanceof DOMElement) {
                    continue;
                }
                $from = $this->child($anchor, "from");
                if (!$from) {
                    continue;
                }
                $blips = $this->find($anchor, "blip");
                if ($blips->length === 0) {
                    continue;
                }
                $startRow = (int) $this->childText($from, "row") + 1;
                if ($startRow > $toRow || $startRow < $fromRow - 50) {
                    continue;
                }
                $col = (int) $this->childText($from, "col");
                $top = (float) $this->childText($from, "rowOff");
                $height = 0.0;
                $to = $this->child($anchor, "to");
                $ext = $this->child($anchor, "ext");
                if ($to) {
                    $endRow = min((int) $this->childText($to, "row") + 1, $startRow + 200);
                    $height = (float) $this->childText($to, "rowOff") - $top;
                    for ($i = $startRow; $i < $endRow; $i++) {
                        $height += $this->rowHeight($sheet, $i);
                    }
                } elseif ($ext) {
                    $height = (float) $ext->getAttribute("cy");
                }
                $centre = $top + max(0, $height) / 2;
                $row = $startRow;
                while ($row <= $toRow && $centre >= $this->rowHeight($sheet, $row)) {
                    $centre -= $this->rowHeight($sheet, $row);
                    $row++;
                }
                if ($row < $fromRow || $row > $toRow) {
                    continue;
                }
                foreach ($blips as $blip) {
                    $rid = $this->relAttr($blip, "embed");
                    if (isset($media[$rid])) {
                        $out[] = array("row" => $row, "col" => $col, "path" => $media[$rid]["target"]);
                    }
                }
            }
        }
        return $out;
    }

    private function childText($node, $tag) {
        $c = $this->child($node, $tag);
        return $c ? $c->textContent : "0";
    }
}
