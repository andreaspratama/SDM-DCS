<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\EmployeeFingerprintUid;

class EmployeeFingerprintUidSeeder extends Seeder
{
    public function run(): void
    {
        $deviceName = 'mesin_baru_um';

        $mappings = [
            181 => '1',   // Lidya Veronica
            187 => '2',   // Lidiana
            196 => '3',   // Welly Bondan Prakoso
            186 => '4',   // Kinasih Ayu Pradia
            185 => '5',   // Andreas Pratama Adi Saputra
            444 => '6',   // Dewina Amelia Aryasanti
            192 => '7',   // Yokhebed Ernest Ratu Tyas
            441 => '8',   // Bong, William Mariano Pratama
            178 => '9',   // Margaretha Yohannes
            184 => '10',  // Francisca Gayatri Maretta Aji
            194 => '11',  // Yosua Lucky Oktavianus
            189 => '12',  // Johan Istanto
            176 => '13',  // Novianti
            190 => '14',  // Devi Betty Putriwulan
            193 => '15',  // Yohana Santoso
            188 => '16',  // Hari Prayoga
            195 => '17',  // Amir Mahmut
            177 => '18',  // Nenielniwati Mendrofa
            179 => '19',  // Talita Saron Bunga Jahja
            182 => '20',  // Wandi Orlando Siahaan
            180 => '21',  // Suryawati
            170 => '22',  // Setyorini
            173 => '23',  // Markus Kristanto
            175 => '24',  // Abdul Aziz
            174 => '25',  // Mariyono
            172 => '26',  // Yessica Kristanti Paramita Putri
            171 => '27',  // Eka Muji Astuti
            191 => '28',  // Monica Lucianti Santoso
            183 => '29',  // Krisetiawan
        ];

        foreach ($mappings as $employeeId => $deviceUid) {
            EmployeeFingerprintUid::updateOrCreate(
                [
                    'employee_id' => $employeeId,
                    'device_name' => $deviceName,
                ],
                [
                    'device_uid' => $deviceUid,
                ]
            );
        }
    }
}
