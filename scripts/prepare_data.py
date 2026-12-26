#!/usr/bin/env python3
"""Prepare clean CSV files about Morocco at the Olympics for Drupal Migrate.

Inputs
------
- data/raw/athlete_events.csv  Kaggle "120 years of Olympic history" (1896-2016).
- data/manual/2020_2024.csv    Tokyo 2020 and Paris 2024, compiled by hand
                               from Wikipedia (rows to check: todo_verify=1).

Outputs (data/clean/)
---------------------
- sports.csv    one row per sport, with French and Arabic names
- editions.csv  one row per Games Morocco took part in
- athletes.csv  one row per athlete
- results.csv   one row per athlete x event x edition

Medal rule: in a team event every player has a row, but the team wins ONE
medal. A medal is therefore one unique (edition, event, medal) triple.

Usage:  python3 scripts/prepare_data.py [--raw PATH] [--manual PATH] [--out DIR]
"""

from __future__ import annotations

import argparse
import re
import sys
import unicodedata
from pathlib import Path

import pandas as pd

ROOT = Path(__file__).resolve().parent.parent

# Machine values used everywhere in Drupal (list fields, URLs).
SEASONS = {"Summer": "ete", "Winter": "hiver"}
MEDALS = {"Gold": "gold", "Silver": "silver", "Bronze": "bronze"}

# Kaggle sport name -> (French, Arabic).
SPORT_NAMES = {
    "Alpine Skiing": ("Ski alpin", "التزلج الألبي"),
    "Archery": ("Tir à l'arc", "الرماية بالقوس"),
    "Athletics": ("Athlétisme", "ألعاب القوى"),
    "Badminton": ("Badminton", "الريشة الطائرة"),
    "Basketball": ("Basket-ball", "كرة السلة"),
    "Beach Volleyball": ("Beach-volley", "الكرة الطائرة الشاطئية"),
    "Biathlon": ("Biathlon", "البياثلون"),
    "Bobsleigh": ("Bobsleigh", "الزلاجة الجماعية"),
    "Boxing": ("Boxe", "الملاكمة"),
    "Breaking": ("Breaking", "البريكينغ"),
    "Canoeing": ("Canoë-kayak", "الكانوي كاياك"),
    "Cross Country Skiing": ("Ski de fond", "التزلج الريفي"),
    "Cycling": ("Cyclisme", "سباق الدراجات"),
    "Diving": ("Plongeon", "الغطس"),
    "Equestrianism": ("Sports équestres", "الفروسية"),
    "Fencing": ("Escrime", "المبارزة"),
    "Football": ("Football", "كرة القدم"),
    "Golf": ("Golf", "الغولف"),
    "Gymnastics": ("Gymnastique", "الجمباز"),
    "Handball": ("Handball", "كرة اليد"),
    "Hockey": ("Hockey sur gazon", "الهوكي على العشب"),
    "Judo": ("Judo", "الجودو"),
    "Karate": ("Karaté", "الكاراتيه"),
    "Luge": ("Luge", "الزحافات"),
    "Modern Pentathlon": ("Pentathlon moderne", "الخماسي الحديث"),
    "Rhythmic Gymnastics": ("Gymnastique rythmique", "الجمباز الإيقاعي"),
    "Rowing": ("Aviron", "التجديف"),
    "Sailing": ("Voile", "الشراع"),
    "Shooting": ("Tir", "الرماية"),
    "Skateboarding": ("Skateboard", "التزلج على اللوح"),
    "Surfing": ("Surf", "ركوب الأمواج"),
    "Swimming": ("Natation", "السباحة"),
    "Synchronized Swimming": ("Natation synchronisée", "السباحة الإيقاعية"),
    "Table Tennis": ("Tennis de table", "كرة الطاولة"),
    "Taekwondo": ("Taekwondo", "التايكوندو"),
    "Tennis": ("Tennis", "التنس"),
    "Triathlon": ("Triathlon", "الترياثلون"),
    "Volleyball": ("Volley-ball", "الكرة الطائرة"),
    "Water Polo": ("Water-polo", "كرة الماء"),
    "Weightlifting": ("Haltérophilie", "رفع الأثقال"),
    "Wrestling": ("Lutte", "المصارعة"),
}

# Kaggle city -> (city FR, country FR, city AR, country AR).
CITIES = {
    "Albertville": ("Albertville", "France", "ألبرتفيل", "فرنسا"),
    "Athina": ("Athènes", "Grèce", "أثينا", "اليونان"),
    "Atlanta": ("Atlanta", "États-Unis", "أتلانتا", "الولايات المتحدة"),
    "Barcelona": ("Barcelone", "Espagne", "برشلونة", "إسبانيا"),
    "Beijing": ("Pékin", "Chine", "بكين", "الصين"),
    "Calgary": ("Calgary", "Canada", "كالغاري", "كندا"),
    "Grenoble": ("Grenoble", "France", "غرونوبل", "فرنسا"),
    "London": ("Londres", "Royaume-Uni", "لندن", "المملكة المتحدة"),
    "Los Angeles": ("Los Angeles", "États-Unis", "لوس أنجلوس", "الولايات المتحدة"),
    "Mexico City": ("Mexico", "Mexique", "مكسيكو", "المكسيك"),
    "Montreal": ("Montréal", "Canada", "مونتريال", "كندا"),
    "Moskva": ("Moscou", "URSS", "موسكو", "الاتحاد السوفيتي"),
    "Munich": ("Munich", "Allemagne de l'Ouest", "ميونخ", "ألمانيا الغربية"),
    "Paris": ("Paris", "France", "باريس", "فرنسا"),
    "Rio de Janeiro": ("Rio de Janeiro", "Brésil", "ريو دي جانيرو", "البرازيل"),
    "Roma": ("Rome", "Italie", "روما", "إيطاليا"),
    "Salt Lake City": ("Salt Lake City", "États-Unis", "سولت ليك سيتي", "الولايات المتحدة"),
    "Sarajevo": ("Sarajevo", "Yougoslavie", "سراييفو", "يوغوسلافيا"),
    "Seoul": ("Séoul", "Corée du Sud", "سول", "كوريا الجنوبية"),
    "Sochi": ("Sotchi", "Russie", "سوتشي", "روسيا"),
    "Sydney": ("Sydney", "Australie", "سيدني", "أستراليا"),
    "Tokyo": ("Tokyo", "Japon", "طوكيو", "اليابان"),
    "Vancouver": ("Vancouver", "Canada", "فانكوفر", "كندا"),
}

# Host city of the editions added by hand (not in Kaggle).
MANUAL_CITIES = {(2020, "Summer"): "Tokyo", (2024, "Summer"): "Paris"}

# Reference: Wikipedia, "Morocco at the Olympics", medal tables
# (https://en.wikipedia.org/wiki/Morocco_at_the_Olympics, read 2026-12-22).
# year -> (athletes, gold, silver, bronze)
WIKIPEDIA_SUMMER = {
    1960: (47, 0, 1, 0), 1964: (20, 0, 0, 0), 1968: (25, 0, 0, 0),
    1972: (35, 0, 0, 0), 1976: (9, 0, 0, 0), 1984: (34, 2, 0, 0),
    1988: (27, 1, 0, 2), 1992: (53, 1, 1, 1), 1996: (34, 0, 0, 2),
    2000: (61, 0, 1, 4), 2004: (55, 2, 1, 0), 2008: (47, 0, 1, 1),
    2012: (63, 0, 0, 1), 2016: (49, 0, 0, 1), 2020: (48, 1, 0, 0),
    2024: (60, 1, 0, 1),
}
WIKIPEDIA_WINTER = {  # year -> athletes (Morocco has never won a Winter medal)
    1968: 5, 1984: 4, 1988: 3, 1992: 12, 2010: 1, 2014: 2,
    2018: 2, 2022: 1, 2026: 2,
}
WIKIPEDIA_TOTAL = (8, 5, 13)


def slugify(text: str) -> str:
    """Return an ASCII, lowercase, dash-separated identifier."""
    text = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")


def name_key(name: str) -> str:
    """Key used to recognise the same athlete across sources.

    "Houssam El-Kord" and "Houssam El Kord" give the same key.
    """
    return slugify(name).replace("-", "")


def edition_id(year: int, season: str) -> str:
    """Stable edition ID, also used in the URL: 1984-ete, 1992-hiver."""
    return f"{int(year)}-{SEASONS[season]}"


def load_kaggle(path: Path) -> pd.DataFrame:
    """Read the Kaggle file and keep only Moroccan rows (Summer and Winter)."""
    df = pd.read_csv(path)
    df = df[df["NOC"] == "MAR"].copy()
    df["Medal"] = df["Medal"].where(df["Medal"].isin(MEDALS.keys()), "")
    df["athlete_id"] = "K" + df["ID"].astype(int).astype(str)
    df["rank"] = ""  # Kaggle has no ranks for non-medallists: never invent one.
    df["source"] = "kaggle"
    return df


def load_manual(path: Path) -> pd.DataFrame:
    """Read the hand-made Tokyo 2020 / Paris 2024 file."""
    df = pd.read_csv(path, dtype=str, keep_default_na=False)
    df["Year"] = df["year"].astype(int)
    df = df.rename(columns={
        "season": "Season", "athlete_name": "Name", "sex": "Sex",
        "sport": "Sport", "event": "Event", "medal": "Medal",
    })
    df["Age"] = float("nan")
    df["City"] = [MANUAL_CITIES[(y, s)] for y, s in zip(df["Year"], df["Season"])]
    df["source"] = "wikipedia"
    return df


def assign_manual_ids(kaggle: pd.DataFrame, manual: pd.DataFrame) -> pd.DataFrame:
    """Give each manual athlete an ID, reusing the Kaggle ID when the name matches."""
    known = {name_key(n): i for n, i in zip(kaggle["Name"], kaggle["athlete_id"])}
    new_ids: dict[str, str] = {}
    ids = []
    for name in manual["Name"]:
        key = name_key(name)
        if key in known:
            ids.append(known[key])
        else:
            new_ids.setdefault(key, f"W{len(new_ids) + 1:04d}")
            ids.append(new_ids[key])
    manual = manual.copy()
    manual["athlete_id"] = ids
    return manual


def count_medals(results: pd.DataFrame) -> pd.DataFrame:
    """Medals per edition, counting a team medal once.

    Returns a DataFrame indexed by edition_id with gold/silver/bronze/total.
    """
    medals = results[results["medal"] != ""]
    unique = medals.drop_duplicates(subset=["edition_id", "event", "medal"])
    table = (unique.groupby(["edition_id", "medal"]).size()
             .unstack(fill_value=0)
             .reindex(columns=list(MEDALS.values()), fill_value=0))
    table["total"] = table.sum(axis=1)
    return table


def build(kaggle: pd.DataFrame, manual: pd.DataFrame | None) -> dict[str, pd.DataFrame]:
    """Build the four clean tables from the Kaggle rows (+ manual rows)."""
    frames = [kaggle]
    if manual is not None and not manual.empty:
        frames.append(assign_manual_ids(kaggle, manual))
    rows = pd.concat(frames, ignore_index=True)
    rows["edition_id"] = [edition_id(y, s) for y, s in zip(rows["Year"], rows["Season"])]
    rows["sport_id"] = rows["Sport"].map(slugify)
    rows["medal"] = rows["Medal"].map(lambda m: MEDALS.get(m, ""))

    # --- results -----------------------------------------------------------
    results = rows[["athlete_id", "Name", "edition_id", "Year", "sport_id",
                    "Event", "rank", "medal", "source"]].copy()
    # Kaggle sometimes repeats the exact same row: keep one.
    results = results.drop_duplicates(subset=["athlete_id", "edition_id", "Event"])
    results = results.sort_values(["Year", "edition_id", "Event", "Name"])
    results["result_id"] = [
        f"{e}-{a}-{slugify(ev)}" for e, a, ev in
        zip(results["edition_id"], results["athlete_id"], results["Event"])
    ]
    results["title"] = [f"{n} — {ev} ({y})" for n, ev, y in
                        zip(results["Name"], results["Event"], results["Year"])]
    results = results.rename(columns={"Event": "event"})[
        ["result_id", "title", "athlete_id", "edition_id", "sport_id",
         "event", "rank", "medal", "source"]]

    # --- sports -----------------------------------------------------------
    sports = rows[["sport_id", "Sport"]].drop_duplicates().sort_values("sport_id")
    sports["name_fr"] = [SPORT_NAMES.get(s, (s, ""))[0] for s in sports["Sport"]]
    sports["name_ar"] = [SPORT_NAMES.get(s, (s, ""))[1] for s in sports["Sport"]]
    sports = sports.rename(columns={"Sport": "name_en"})

    # --- medals (needed by editions and athletes) -------------------------
    medal_table = count_medals(results)

    # --- editions ---------------------------------------------------------
    eds = (rows.groupby(["edition_id", "Year", "Season", "City"])["athlete_id"]
           .nunique().reset_index(name="athletes_count")
           .sort_values(["Year", "Season"], ascending=[True, False]))
    editions = []
    for e in eds.itertuples(index=False):
        city_fr, country_fr, city_ar, country_ar = CITIES.get(e.City, (e.City, "", "", ""))
        m = medal_table.loc[e.edition_id] if e.edition_id in medal_table.index else None
        g, s, b, t = (int(m["gold"]), int(m["silver"]), int(m["bronze"]), int(m["total"])) \
            if m is not None else (0, 0, 0, 0)
        season_fr = "d'été" if e.Season == "Summer" else "d'hiver"
        season_ar = "الصيفية" if e.Season == "Summer" else "الشتوية"
        summary_fr = (f"Le Maroc a participé aux Jeux olympiques {season_fr} de {e.Year} "
                      f"à {city_fr} avec {e.athletes_count} athlète(s) recensé(s). "
                      f"Bilan : {t} médaille(s) ({g} or, {s} argent, {b} bronze).")
        summary_ar = (f"شارك المغرب في الألعاب الأولمبية {season_ar} {e.Year} في "
                      f"{city_ar or e.City}. عدد الرياضيين: {e.athletes_count}. "
                      f"الميداليات: {t} (ذهبية: {g}، فضية: {s}، برونزية: {b}).")
        editions.append({
            "edition_id": e.edition_id, "year": e.Year, "season": SEASONS[e.Season],
            "title_fr": f"{city_fr} {e.Year}", "title_ar": f"{city_ar or e.City} {e.Year}",
            "city_fr": city_fr, "city_ar": city_ar, "country_fr": country_fr,
            "country_ar": country_ar, "athletes_count": e.athletes_count,
            "summary_fr": summary_fr, "summary_ar": summary_ar,
        })
    editions = pd.DataFrame(editions)

    # --- athletes ---------------------------------------------------------
    rows["birth_guess"] = rows["Year"] - rows["Age"]  # +/- 1 year, see README
    athletes = []
    for aid, grp in rows.groupby("athlete_id", sort=False):
        births = grp["birth_guess"].dropna()
        athletes.append({
            "athlete_id": aid,
            "name": grp["Name"].iloc[0],
            "sex": grp["Sex"].iloc[0],
            "birth_year": int(births.mode().iloc[0]) if not births.empty else "",
            "sport_ids": "|".join(sorted(grp["sport_id"].unique())),
            "edition_ids": "|".join(sorted(grp["edition_id"].unique())),
            "is_medalist": int((grp["medal"] != "").any()),
            "source": "|".join(sorted(grp["source"].unique())),
        })
    athletes = pd.DataFrame(athletes).sort_values("name")

    return {"sports": sports, "editions": editions, "athletes": athletes,
            "results": results, "medals": medal_table}


def check_against_wikipedia(editions: pd.DataFrame, medals: pd.DataFrame) -> list[str]:
    """Compare medals (and, for information, athlete counts) with Wikipedia."""
    problems = []
    for e in editions.itertuples(index=False):
        m = medals.loc[e.edition_id] if e.edition_id in medals.index else None
        got = (int(m["gold"]), int(m["silver"]), int(m["bronze"])) if m is not None else (0, 0, 0)
        if e.season == "ete":
            ref = WIKIPEDIA_SUMMER.get(e.year)
            if ref is None:
                problems.append(f"{e.edition_id}: absent du tableau Wikipedia")
            elif got != ref[1:]:
                problems.append(f"{e.edition_id}: médailles {got} ≠ Wikipedia {ref[1:]}")
        elif got != (0, 0, 0):
            problems.append(f"{e.edition_id}: médaille d'hiver inattendue {got}")
    total = tuple(int(medals[c].sum()) for c in ("gold", "silver", "bronze"))
    if total != WIKIPEDIA_TOTAL:
        problems.append(f"Total {total} ≠ Wikipedia {WIKIPEDIA_TOTAL}")
    missing = sorted(set(WIKIPEDIA_SUMMER) - set(editions.loc[editions.season == "ete", "year"]))
    for year in missing:
        problems.append(f"{year}-ete: présent sur Wikipedia mais absent des données")
    return problems


def print_summary(data: dict[str, pd.DataFrame], problems: list[str]) -> None:
    eds, medals = data["editions"], data["medals"]
    print("\n=== Maroc Olympique : résumé des données ===")
    print(f"Éditions : {len(eds)}   Athlètes : {len(data['athletes'])}   "
          f"Résultats : {len(data['results'])}   Sports : {len(data['sports'])}\n")
    print(f"{'Édition':<12}{'Athl.':>6}{'Wiki':>6}{'Or':>5}{'Arg':>5}{'Brz':>5}{'Tot':>5}")
    for e in eds.itertuples(index=False):
        m = medals.loc[e.edition_id] if e.edition_id in medals.index else None
        g, s, b, t = (m["gold"], m["silver"], m["bronze"], m["total"]) if m is not None else (0,) * 4
        ref = (WIKIPEDIA_SUMMER.get(e.year, ("?",))[0] if e.season == "ete"
               else WIKIPEDIA_WINTER.get(e.year, "?"))
        print(f"{e.edition_id:<12}{e.athletes_count:>6}{ref:>6}{g:>5}{s:>5}{b:>5}{t:>5}")
    tot = [int(medals[c].sum()) for c in ("gold", "silver", "bronze", "total")]
    print(f"{'TOTAL':<24}{tot[0]:>5}{tot[1]:>5}{tot[2]:>5}{tot[3]:>5}")
    print("(Wiki = nombre d'athlètes selon Wikipedia ; un écart est fréquent, "
          "Kaggle et Wikipedia ne comptent pas toujours les remplaçants.)")
    winter_missing = sorted(set(WIKIPEDIA_WINTER) - set(eds.loc[eds.season == "hiver", "year"]))
    if winter_missing:
        print(f"Info : Jeux d'hiver absents des sources ({', '.join(map(str, winter_missing))}) ;"
              " aucune médaille en jeu.")
    if problems:
        print("\n!!! ÉCARTS AVEC WIKIPEDIA :")
        for p in problems:
            print(f"  - {p}")
    else:
        print("\nOK : les médailles correspondent au tableau Wikipedia "
              f"({WIKIPEDIA_TOTAL[0]} or, {WIKIPEDIA_TOTAL[1]} argent, {WIKIPEDIA_TOTAL[2]} bronze).")


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    parser.add_argument("--raw", type=Path, default=ROOT / "data/raw/athlete_events.csv")
    parser.add_argument("--manual", type=Path, default=ROOT / "data/manual/2020_2024.csv")
    parser.add_argument("--out", type=Path, default=ROOT / "data/clean")
    args = parser.parse_args(argv)

    if not args.raw.exists():
        print(f"Fichier introuvable : {args.raw}\nTéléchargez athlete_events.csv depuis "
              "Kaggle et placez-le dans data/raw/.", file=sys.stderr)
        return 2
    kaggle = load_kaggle(args.raw)
    manual = load_manual(args.manual) if args.manual.exists() else None
    data = build(kaggle, manual)

    args.out.mkdir(parents=True, exist_ok=True)
    for name in ("sports", "editions", "athletes", "results"):
        data[name].to_csv(args.out / f"{name}.csv", index=False)

    unknown = sorted(set(data["sports"]["name_en"]) - set(SPORT_NAMES))
    if unknown:
        print(f"Sports sans traduction (à compléter dans SPORT_NAMES) : {unknown}")
    if manual is not None:
        todo = manual[manual["todo_verify"] == "1"]
        print(f"Lignes manuelles à vérifier (todo_verify=1) : {len(todo)}")

    problems = check_against_wikipedia(data["editions"], data["medals"])
    print_summary(data, problems)
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
