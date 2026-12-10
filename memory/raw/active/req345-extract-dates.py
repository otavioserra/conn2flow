"""Read only: extract date maps from a MariaDB dump; never import SQL."""
import json
import re
import sys
from pathlib import Path


def tuples(values):
    pos = 0
    escapes = {'0': '\0', 'n': '\n', 'r': '\r', 't': '\t', 'b': '\b', 'Z': '\x1a'}
    while pos < len(values):
        if values[pos] in ',; \r\n':
            pos += 1
            continue
        assert values[pos] == '(', 'Expected tuple'
        pos += 1
        row = []
        while True:
            if values[pos] == "'":
                pos += 1
                chars = []
                while True:
                    char = values[pos]
                    pos += 1
                    if char == '\\':
                        char = values[pos]
                        pos += 1
                        chars.append(escapes.get(char, char))
                    elif char == "'":
                        if pos < len(values) and values[pos] == "'":
                            chars.append("'")
                            pos += 1
                        else:
                            break
                    else:
                        chars.append(char)
                value = ''.join(chars)
            else:
                start = pos
                while values[pos] not in ',)':
                    pos += 1
                value = values[start:pos]
                if value == 'NULL':
                    value = None
            row.append(value)
            if values[pos] == ')':
                pos += 1
                break
            assert values[pos] == ',', 'Expected separator'
            pos += 1
        yield row


source = Path(sys.argv[1])
columns = {}
maps = {'paginas': [], 'publisher_pages': []}
table = None
insert_table = None
with source.open(encoding='utf-8') as stream:
    for line in stream:
        match = re.match(r'CREATE TABLE `([^`]+)`', line)
        if match:
            table = match[1]
            if table in maps:
                columns[table] = []
        if table in maps and line.startswith('  `'):
            columns[table].append(line.split('`')[1])
        if line.startswith(') ENGINE'):
            table = None
        match = re.match(r'INSERT INTO `(paginas|publisher_pages)` VALUES\s*$', line)
        if match:
            insert_table = match[1]
            continue
        for name in maps:
            prefix = 'INSERT INTO `' + name + '` VALUES '
            if line.startswith(prefix) or (insert_table == name and line.startswith('(')):
                payload = line[len(prefix):] if line.startswith(prefix) else line
                for values in tuples(payload):
                    assert len(values) == len(columns[name]), 'Column mismatch'
                    record = dict(zip(columns[name], values))
                    keep = (['id_paginas', 'id', 'publisher_id', 'language', 'data_criacao', 'data_modificacao']
                            if name == 'paginas' else ['page_id', 'publisher_id', 'language', 'fields_values'])
                    maps[name].append({key: record[key] for key in keep})
                if line.rstrip().endswith(';'):
                    insert_table = None
assert maps['paginas'] and maps['publisher_pages']
target = Path(sys.argv[2])
target.write_text(json.dumps(maps, ensure_ascii=False), encoding='utf-8')
target.chmod(0o600)
print(json.dumps({name: len(rows) for name, rows in maps.items()}))
