<?php

/*
  IO_HEIF class - v4.2
  (c) 2017/07/26 yoya@awm.jp
  ref) https://mpeg.chiariglione.org/standards/mpeg-h/image-file-format
 */

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/Bit.php';
    require_once 'IO/ISOBMFF.php';
}
require_once dirname(__FILE__).'/HEIF/HEVC.php';

class IO_HEIF extends IO_ISOBMFF {
    function fromHEVC($hevcdata, $opts = array()) {
        $itemID = 1;
        //
        $hevc = new IO_HEIF_HEVC();
        $hevc->input($hevcdata);
        $mdatData = $hevc->getMDATdata();
        $offsetRelative = 8;
        $ftyp = ["type" => "ftyp",
                 "major" => "heic", "alt" => ["mif1", "heic"] ];
        $mdat = ["type" => "mdat", "data" => $mdatData,
                 "_mdatId" => $itemID, "_offsetRelative" => $offsetRelative ];
        $hdlr = ["type" => "hdlr", "version" => 0, "flags" => 0,
                 "componentType" => "\0\0\0\0",
                 "componentSubType" => "pict",
                 "componentManufacturer" => "\0\0\0\0",
                 "componentFlags" => 0, "componentFlagsMask" => 0,
                 "componentName" => "IO_HEIF pict Handler" ];
        $pitm = ["type" => "pitm",  "version" => 0, "flags" => 0,
                 "itemID" => $itemID];
        if (false) { // use base offset only
            $baseOffsetSize = 4;
            $offsetSize = 0;
        } else {    // using extent offset only
            $baseOffsetSize = 0;
            $offsetSize = 4;
        }
        $iloc = ["type" => "iloc",  "version" => 0, "flags" => 0,
                 "offsetSize" => $offsetSize, "lengthSize" => 4,
                 "baseOffsetSize" => $baseOffsetSize,
                 "itemArray" => [
                     ["itemID" => 1, "dataReferenceIndex" => 0,
                      "baseOffset" => 0,
                      "extentArray" => [
                          [ "extentOffset" => 0,
                            "extentLength" => strlen($mdatData) ]
                      ],
                      "_mdatId" => $itemID, "_offsetRelative" => $offsetRelative,
                     ],
                 ]];
        $iinf = ["type" => "iinf", "version" => 0, "flags" => 0,
                 "boxList" => [
                     ["type" => "infe", "version" => 2, "flags" => 0,
                      "itemID" => $itemID,
                      "itemProtectionIndex" => 0,
                      "itemType" => "hvc1",
                      "itemName" => "Image"]
                 ]];
        $ispe = $hevc->getISPE();
        $pasp = $hevc->getPASP();
        $hvcC = $hevc->getHEVCConfig();
        $ipma = ["type" => "ipma",
                 "version" => 0, "flags" => 0,
                 "entryArray" => [
                     ["itemID" => $itemID,
                      "associationArray" => [
                          ["essential" => 0, "propertyIndex" => 1],
                          ["essential" => 0, "propertyIndex" => 2],
                          ["essential" => 1, "propertyIndex" => 3]
                      ]]
                 ]];
        $iprp = ["type" => "iprp",
                 "boxList" => [
                     ["type" => "ipco",
                      "boxList" => [$ispe, $pasp, $hvcC] ],
                     $ipma
                 ]];
        $meta = ["type" => "meta", "version" => 0, "flags" => 0,
                 "boxList" => [$hdlr, $pitm, $iloc, $iinf, $iprp] ];
        $this->boxTree = [$ftyp, $mdat, $meta];
        $this->_isobmffData = null;
        // Also support older IO_ISOBMFF releases without invalidateBoxCaches().
        $this->cacheItemBoxesByItemIDTable = null;
        $this->cachePropBoxByPropIndexTable = null;
        $this->propTree = null;
        $this->itemTree = null;
    }
    function toHEVC($opts = array()) {
        echo $this->getHEVC($opts);
    }

    // Assemble the complete stream before writing anything to stdout.
    function getHEVC($opts = array()) {
        $buildInfo = $this->getHEVCBuildInfo($this->boxTree);
        $itemID = null;
        if (isset($opts["ItemID"])) {
            $itemID = $opts["ItemID"];
        } else if (isset($opts["RoleType"])) {
            switch ($opts["RoleType"]) {
            case "master": // primary ???
            case "primary":
            case "pitm":
                $pitmArr = $this->getBoxesByTypes(["pitm"]);
                if (count($pitmArr) != 1) {
                    throw new Exception("toHEVC: expected one primary item");
                }
                $itemID = $pitmArr[0]["itemID"];
                break;
            case "thumbnail":
            case "thmb":
                $thmbArr = $this->getBoxesByTypes(["thmb"]);
                if (count($thmbArr) !== 1) {
                    throw new Exception("toHEVC: count(thmbArr) must be 1");
                }
                $itemID = $thmbArr[0]["fromItemID"];
                break;
            case "auxiliary":
            case "auxl":
            case "aux":
                // urn:mpeg:hevc:2015:auxid:1 - transparent
                // urn:mpeg:hevc:2015:auxid:2 - depthmap
                // iphone depthmap
                // urn:com:apple:photo:2018:aux:portraiteffectsmatte"
                if (! isset($opts["urn"])) {
                    throw new Exception("toHEVC: auxiliary need to specify urn");
                }
                $auxCBoxes = $buildInfo["auxC"];
                foreach ($auxCBoxes as $i => $auxC) {
                    if ($auxC["auxType"] == $opts["urn"]) {
                        $itemID = $i;
                        break;
                    }
                }
                break;
            default:
                throw new Exception("toHEVC: unknown role type:".$opts["RoleType"]);
            } 
        }
        if (is_null($itemID)) {
            throw new Exception("toHEVC: can't found itemID");
        }
        if (! isset($buildInfo["iloc"][$itemID], $buildInfo["hvcC"][$itemID])) {
            throw new Exception("toHEVC: item $itemID needs both iloc and hvcC");
        }
        $loc = $buildInfo["iloc"][$itemID];
        $hvcC = $buildInfo["hvcC"][$itemID];
        $result = "";
        foreach ($hvcC["nals"] as $nal) {
            $result .= "\0\0\0\1".$nal;
        }
        $source = $this->_isobmffData;
        $base = 0;
        if (! empty($loc["dataReferenceIndex"])) {
            throw new Exception("toHEVC: external data reference");
        }
        if (! empty($loc["constructionMethod"])) {
            $idat = $this->getBoxesByTypes(["idat"]);
            if (($loc["constructionMethod"] != 1) || (count($idat) != 1)) {
                throw new Exception("toHEVC: unsupported item location");
            }
            $header = empty($idat[0]["_largesize"]) ? 8 : 16;
            $base = $idat[0]["_offset"] + $header;
            $size = $idat[0]["_length"] - $header;
        } else {
            if (is_null($source)) {
                // fromHEVC() constructs a single in-memory mdat with offset zero.
                $mdat = $this->getBoxesByTypes(["mdat"]);
                if (! isset($mdat[0]["data"])) {
                    throw new Exception("toHEVC: missing media data");
                }
                $source = $mdat[0]["data"];
            }
            $size = strlen($source);
        }
        $data = "";
        foreach ($loc["extents"] as $extent) {
            list($offset, $length) = $extent;
            if (($offset < 0) || ($length < 0) || ($offset > $size) || ($length > $size - $offset)) {
                throw new Exception("toHEVC: extent outside item data");
            }
            $data .= substr($source, $base + $offset, $length);
        }
        $width = isset($hvcC["lengthSize"]) ? $hvcC["lengthSize"] : 4;
        if (($width == 3) || ($data === "")) {
            throw new Exception("toHEVC: invalid NAL length size or empty item");
        }
        $mdatBit = new IO_Bit();
        $mdatBit->input($data);
        while ($mdatBit->hasNextData()) {
            if (! $mdatBit->hasNextData($width)) {
                throw new Exception("toHEVC: incomplete NAL length");
            }
            $len = $mdatBit->getUIBits(8 * $width);
            if (($len < 2) || ! $mdatBit->hasNextData($len)) {
                throw new Exception("toHEVC: invalid NAL length");
            }
            $result .= "\0\0\0\1".$mdatBit->getData($len);
        }
        return $result;
    }

    function getHEVCBuildInfo($boxList) {
        $buildInfo = $this->getHEVCBuildInfoBoxList($boxList);
        if (! isset($buildInfo["ipco"], $buildInfo["ipma"])) {
            throw new Exception("toHEVC: missing item properties");
        }
        $ipco = $buildInfo["ipco"];
        $hvcCBoxes = [];
        $auxCBoxes = [];
        foreach ($buildInfo["ipma"] as $itemID => $propIndices) {
            foreach ($propIndices as $index) {
                if ($index == 0) {
                    continue;
                }
                if (! isset($ipco[$index])) {
                    throw new Exception("toHEVC: missing property $index");
                }
                $box = $ipco[$index];
                switch ($box["type"]) {
                case "hvcC":
                    $hvcCBoxes[$itemID] = $box;
                    break;
                case "auxC":
                    $auxCBoxes[$itemID] = $box;
                    break;
                }
            }
        }
        $buildInfo["hvcC"] = $hvcCBoxes;
        $buildInfo["auxC"] = $auxCBoxes;
        return $buildInfo;
    }

    // bi-direct recursive call with getHEVCBuildInfoBox
    function getHEVCBuildInfoBoxList($boxList) {
        $buildInfo = array();
        foreach ($boxList as $box) {
            $buildInfo += $this->getHEVCBuildInfoBox($box);
        }
        return $buildInfo;

    }
    function getHEVCBuildInfoBox($box) {
        $buildInfo = array();
        switch ($box["type"]) {
        case "ipco":
            $propArray = [];
            foreach ($box["boxList"] as $index_minus1 => $propBox) {
                $prop = null;
                $type = $propBox["type"];
                switch ($type) {
                case "hvcC":
                    $nalArray = array();
                    foreach ($propBox["nalArrays"] as $nal) {
                        foreach ($nal["nalus"] as $nu) {
                            $nalArray[] = $nu["nalUnit"];
                        }
                    }
                    $prop = ["type" => $type, "nals" => $nalArray,
                             "profile" => $propBox["profileIdc"],
                             "chrome" => $propBox["chromaFormat"]];
                    // Preserve the public build-info shape for the usual 4-byte length.
                    if (isset($propBox["lengthSizeMinusOne"]) && ($propBox["lengthSizeMinusOne"] != 3)) {
                        $prop["lengthSize"] = 1 + $propBox["lengthSizeMinusOne"];
                    }
                    break;
                case "ispe":
                    $prop = ["type" => $type,
                             "width"  => $propBox["width"],
                             "height" => $propBox["height"]];
                    break;
                case "auxC":
                    $prop = ["type" => $type,
                             "auxType" => $propBox["auxType"],
                             "auxSubType" => $propBox["auxSubType"]];
                    break;
                default:
                    //$prop = ["type" => $type, "box" => $propBox];
                    $prop = ["type" => $type];
                    break;
                }
                if (! is_null($prop)) {
                    $index = $index_minus1 + 1; // index is 1-origin
                    $propArray[$index] = $prop;
                }
            }
            $buildInfo += array("ipco" => $propArray);
            break;
        case "ipma":
            $entryArray = array();
            foreach ($box["entryArray"] as $entry) {
                $assocArray = array();
                foreach ($entry["associationArray"] as $assoc) {
                    $assocArray[] = $assoc["propertyIndex"];
                }
                $entryArray[$entry["itemID"]] = $assocArray;
            }
            $buildInfo += array("ipma" => $entryArray);
            break;
        case "iloc":
            $itemArray = array();
            foreach ($box["itemArray"] as $item) {
                $baseOffset = $item["baseOffset"];
                $extents = array();
                foreach ($item["extentArray"] as $extent) {
                    $extents[] = array($baseOffset + $extent["extentOffset"],
                                       $extent["extentLength"]);
                }
                $loc = array("extents" => $extents);
                foreach (["constructionMethod", "dataReferenceIndex"] as $key) {
                    if (! empty($item[$key])) {
                        $loc[$key] = $item[$key];
                    }
                }
                $itemArray[$item["itemID"]] = $loc;
            }
            $buildInfo += array("iloc" => $itemArray);
            break;
        }
        if (isset($box["boxList"])) {
            $buildInfo += $this->getHEVCBuildInfoBoxList($box["boxList"]);
        }
        return $buildInfo;
    }
}
