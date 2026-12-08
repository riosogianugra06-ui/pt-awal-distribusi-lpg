#!/usr/bin/env python3
"""Verifikasi docs/docs12-test-case.xlsx (45 kasus, kolom wajib).

Jalur cek: python scripts/verify_docs12_test_case.py
"""

import openpyxl

PATH = "docs/docs12-test-case.xlsx"
HEADERS = ["STORY", "TC_ID", "TEST SUMMARY", "ACTION STEP", "EXPECTED RESULT", "ACTUAL RESULT", "STATUS"]


def main():
    wb = openpyxl.load_workbook(PATH, data_only=False)
    ws = wb.active

    # Kolom header
    header = [ws.cell(row=1, column=col).value for col in range(1, 8)]
    assert header == HEADERS, f"Header berbeda: {header}"

    # Data rows: baris 2..N
    baris = []
    for r in range(2, ws.max_row + 1):
        row = [ws.cell(row=r, column=c).value for c in range(1, 8)]
        if all(v in (None, "") for v in row):
            continue
        baris.append(row)

    print(f"file: {PATH}")
    print(f"baris data: {len(baris)}")
    assert len(baris) == 59, f"Jumlah baris harus 59 (48 FR + 11 NFR), ditemukan {len(baris)}"

    ids = [str(r[1]) for r in baris]
    assert len(set(ids)) == 59, "TC_ID tidak unik"
    print("TC_ID:", ids[:5], "...", ids[-3:])
    import re
    nums = sorted(int(re.sub(r"\D", "", i)) for i in ids)
    expected_nums = list(range(1, 60))
    assert nums == expected_nums, f"Nomor TC tidak kontigu: {nums[:5]}...{nums[-3:]}"
    print("Nomor TC contigu TC-001..TC-059 OK")

    statuses = {str(r[6]) for r in baris}
    print("status:", statuses)
    assert statuses == {"Belum diuji"}, statuses

    # Freeze pane & wrap check (opsional)
    print("freeze_panes:", ws.freeze_panes)
    print("maksimal baris x kolom:", ws.max_row, "x", ws.max_column)
    print("OK: dokumen lengkap.")


if __name__ == "__main__":
    main()
