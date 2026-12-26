import type { FieldRecords, FrostAndHeat, Records } from '../../src/api/records';

function field(warm: number, cold: number): FieldRecords {
  return {
    n: 120,
    warm: [
      { rank: 1, reading_date: '2011-08-20', value_tenths: warm },
      { rank: 2, reading_date: '2003-08-10', value_tenths: warm - 5 },
      { rank: 2, reading_date: '2019-07-25', value_tenths: warm - 5 },
    ],
    cold: [{ rank: 1, reading_date: '1985-01-10', value_tenths: cold }],
  };
}

export const records: Records = {
  month: null,
  fields: { current: field(341, -167), min: field(236, -211), max: field(498, -88) },
  range: {
    n: 118,
    largest: [
      { rank: 1, reading_date: '2011-08-20', value_tenths: 284, min_tenths: 214, max_tenths: 498 },
    ],
  },
  jumps: {
    n: 110,
    rises: [
      {
        rank: 1,
        reading_date: '2010-01-05',
        value_tenths: 145,
        from_date: '2009-12-31',
        from_tenths: -95,
        to_tenths: 50,
      },
    ],
    drops: [],
  },
};

export const frostAndHeat: FrostAndHeat = {
  years: [
    { year: 2026, readings: 70, frost: 9, ice: 1, warm: 20, hot: 4, reliable: true, running: true },
    {
      year: 1979,
      readings: 30,
      frost: 12,
      ice: 3,
      warm: 5,
      hot: 0,
      reliable: false,
      running: false,
    },
  ],
  winters: [
    {
      start_year: 2026,
      readings: 30,
      frost: 2,
      first_frost: '2026-11-25',
      last_frost: '2026-12-05',
      running: true,
    },
    {
      start_year: 1999,
      readings: 72,
      frost: 0,
      first_frost: null,
      last_frost: null,
      running: false,
    },
  ],
  runs: {
    frost: [{ rank: 1, start: '1985-01-05', end: '1985-02-10', length: 8 }],
    ice: [],
    warm: [{ rank: 1, start: '2003-07-20', end: '2003-08-25', length: 8 }],
    hot: [{ rank: 1, start: '2019-07-25', end: '2019-07-31', length: 2 }],
  },
};
