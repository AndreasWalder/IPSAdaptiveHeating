#!/usr/bin/env python3
"""Compare local Danfoss ECL Tool XML files; never uploads, writes or applies parameters."""
import argparse
import collections
import json
from pathlib import Path
import xml.etree.ElementTree as ET

NS = "{schema.danfoss.com/ecl}"
CLOCK = {"64045", "64046", "64047"}
# Only non-sensitive, documented numeric plant settings display their actual values.
SHOW = {"11500", "12500", "15017", "15052", "11184", "11185", "11186", "11187", "15186", "11175", "11177", "11178"}

def load(path):
    raw = Path(path).read_bytes()
    if len(raw) > 5 * 1024 * 1024 or b"<!DOCTYPE" in raw.upper() or b"<!ENTITY" in raw.upper():
        raise ValueError("Keine zulässige ECL-Exportdatei.")
    root = ET.fromstring(raw)
    if root.tag != NS + "ECL_configuration":
        raise ValueError("Kein Danfoss ECL-Konfigurationsexport.")
    params = collections.defaultdict(list)
    for group in root.iter(NS + "Group"):
        group_no = group.attrib.get("GroupNo.", "")
        for p in group.findall(NS + "Param"):
            pnu = p.attrib.get("PNU", "")
            if not pnu.isdecimal():
                raise ValueError("Ungültige Parameterkennung.")
            # Keep duplicates in separate groups; compare multiplicity, never silently overwrite.
            params[(group_no, pnu)].append((p.attrib.get("Writable") == "TRUE", p.attrib.get("Value")))
    return dict(params)

def compare(old, new):
    result = {"ParameterRecordsBefore": sum(map(len, old.values())),
              "ParameterRecordsAfter": sum(map(len, new.values())),
              "WritableChanges": [], "ClockChanges": [], "ReadOnlyChanges": 0,
              "StructureChanges": [], "WriteEnabled": False}
    for group, pnu in sorted(old.keys() | new.keys(), key=lambda k: (k[0], int(k[1]))):
        a, b = old.get((group, pnu), []), new.get((group, pnu), [])
        if len(a) != len(b) or len(a) != 1 or a[0][0] != b[0][0]:
            if a != b:
                result["StructureChanges"].append({"Group": group, "PNU": pnu, "BeforeCount": len(a), "AfterCount": len(b)})
            continue
        if a == b:
            continue
        if not b[0][0]:
            result["ReadOnlyChanges"] += 1
            continue
        entry = {"Group": group, "PNU": pnu}
        if pnu in SHOW:
            try:
                entry.update(Before=float(a[0][1].replace(",", ".")), After=float(b[0][1].replace(",", ".")))
            except (ValueError, TypeError, AttributeError):
                pass
        result["ClockChanges" if pnu in CLOCK else "WritableChanges"].append(entry)
    return result

if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("old")
    parser.add_argument("new")
    args = parser.parse_args()
    print(json.dumps(compare(load(args.old), load(args.new)), ensure_ascii=False, indent=2))
