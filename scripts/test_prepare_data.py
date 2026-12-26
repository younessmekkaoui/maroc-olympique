"""Unit tests for prepare_data.py (run: python3 -m unittest scripts/test_prepare_data.py).

The rows below are a SYNTHETIC fixture with fake athletes, made only to test
the logic. They are not real Olympic data.
"""

import sys
import unittest
from pathlib import Path

import pandas as pd

sys.path.insert(0, str(Path(__file__).resolve().parent))
import prepare_data as pdata  # noqa: E402

COLUMNS = ["ID", "Name", "Sex", "Age", "Height", "Weight", "Team", "NOC", "Games",
           "Year", "Season", "City", "Sport", "Event", "Medal"]


def kaggle_fixture() -> pd.DataFrame:
    rows = [
        # A team bronze: three fake players, one event -> ONE medal.
        [1, "Player One", "M", 22, None, None, "Morocco", "MAR", "2000 Summer", 2000,
         "Summer", "Sydney", "Football", "Football Men's Football", "Bronze"],
        [2, "Player Two", "M", 23, None, None, "Morocco", "MAR", "2000 Summer", 2000,
         "Summer", "Sydney", "Football", "Football Men's Football", "Bronze"],
        [3, "Player Three", "M", 24, None, None, "Morocco", "MAR", "2000 Summer", 2000,
         "Summer", "Sydney", "Football", "Football Men's Football", "Bronze"],
        # An individual gold and a non-medallist.
        [4, "Runner Four", "F", 25, None, None, "Morocco", "MAR", "2000 Summer", 2000,
         "Summer", "Sydney", "Athletics", "Athletics Women's 800 metres", "Gold"],
        [5, "Runner Five", "M", 30, None, None, "Morocco", "MAR", "2004 Summer", 2004,
         "Summer", "Athina", "Athletics", "Athletics Men's Marathon", None],
        # Another country: must be filtered out.
        [6, "Someone Else", "M", 30, None, None, "France", "FRA", "2004 Summer", 2004,
         "Summer", "Athina", "Athletics", "Athletics Men's Marathon", "Gold"],
    ]
    return pd.DataFrame(rows, columns=COLUMNS)


class PrepareDataTest(unittest.TestCase):

    def setUp(self):
        raw = kaggle_fixture()
        tmp = Path(self._testMethodName + ".csv")
        raw.to_csv(tmp, index=False)
        self.addCleanup(tmp.unlink)
        self.kaggle = pdata.load_kaggle(tmp)
        self.data = pdata.build(self.kaggle, None)

    def test_only_moroccan_rows(self):
        self.assertEqual(len(self.kaggle), 5)

    def test_team_medal_counts_once(self):
        medals = self.data["medals"]
        self.assertEqual(medals.loc["2000-ete", "bronze"], 1)
        self.assertEqual(medals.loc["2000-ete", "gold"], 1)
        self.assertEqual(medals.loc["2000-ete", "total"], 2)
        # ...but every player keeps their own result row.
        bronze_rows = self.data["results"][self.data["results"]["medal"] == "bronze"]
        self.assertEqual(len(bronze_rows), 3)

    def test_no_invented_rank(self):
        self.assertTrue((self.data["results"]["rank"] == "").all())

    def test_editions_and_ids(self):
        eds = self.data["editions"].set_index("edition_id")
        self.assertEqual(list(eds.index), ["2000-ete", "2004-ete"])
        self.assertEqual(eds.loc["2000-ete", "athletes_count"], 4)
        self.assertEqual(eds.loc["2004-ete", "city_fr"], "Athènes")

    def test_athletes(self):
        ath = self.data["athletes"].set_index("athlete_id")
        self.assertEqual(ath.loc["K4", "birth_year"], 1975)
        self.assertEqual(ath.loc["K4", "is_medalist"], 1)
        self.assertEqual(ath.loc["K5", "is_medalist"], 0)

    def test_manual_rows_reuse_kaggle_id(self):
        manual = pd.DataFrame([{
            "Year": 2024, "Season": "Summer", "Name": "Runner-Five", "Sex": "M",
            "Sport": "Athletics", "Event": "Athletics Men's Marathon", "rank": "12",
            "Medal": "", "Age": float("nan"), "City": "Paris", "source": "wikipedia",
            "todo_verify": "",
        }])
        data = pdata.build(self.kaggle, manual)
        ath = data["athletes"].set_index("athlete_id")
        self.assertEqual(ath.loc["K5", "edition_ids"], "2004-ete|2024-ete")

    def test_sport_translation(self):
        sports = self.data["sports"].set_index("sport_id")
        self.assertEqual(sports.loc["athletics", "name_fr"], "Athlétisme")


if __name__ == "__main__":
    unittest.main()
