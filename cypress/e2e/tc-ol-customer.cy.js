/// <reference types="cypress" />

// =========================================================================
// TC-OL-001 s.d. TC-OL-004 - End-to-End Suite Customer (OutdoorLaundry System)
// Alur yang diuji:
// 1. Login customer dengan kredensial valid (Positif)
// 2. Login customer dengan password salah (Negatif)
// 3. Menambah satu gear baru ke Koleksi Gear
// 4. Membuat pesanan laundry baru (Booking Service)
// =========================================================================

const CUSTOMER_EMAIL = 'test@gmail.com';
const CUSTOMER_PASS = '123456';
const WRONG_PASS = 'salah123';
const GEAR_NAME = 'Carrier Deuter 60L';

// Helper untuk login ulang karena Cypress mereset cookie/session antar blok it()
function loginCustomer(email, password) {
  cy.visit('login.php');
  cy.get('input[name="email"]').clear().type(email);
  cy.get('input[name="password"]').clear().type(password);
  cy.get('button[type="submit"]').click();
}

describe('OutdoorLaundry System - Customer End-to-End Suite', () => {
  it('TC-OL-001: Login customer valid mengarahkan ke dashboard customer', () => {
    loginCustomer(CUSTOMER_EMAIL, CUSTOMER_PASS);

    // Pastikan berhasil redirect ke dashboard customer dan nama user tampil
    cy.url().should('include', 'dashboard_customer.php');
    cy.contains('h1', 'Halo, Customer!').should('be.visible');
  });

  it('TC-OL-002: Login dengan password salah menampilkan pesan error', () => {
    loginCustomer(CUSTOMER_EMAIL, WRONG_PASS);

    // Pastikan tertahan di halaman login dengan notifikasi error
    cy.url().should('include', 'login.php?error=1');
    cy.contains('Email atau password salah!').should('be.visible');
  });

  it('TC-OL-003: Customer dapat menambahkan satu gear baru ke Koleksi Gear', () => {
    loginCustomer(CUSTOMER_EMAIL, CUSTOMER_PASS);
    cy.url().should('include', 'dashboard_customer.php');

    // Buka modal pilih aksi lalu pilih Tambah Satu Gear
    cy.contains('button', /^\+ Tambah Gear$/).click();
    cy.get('#modalView_choices').should('be.visible');
    cy.get('#modalView_choices').contains('button', 'Tambah Satu Gear').click();

    // Isi form Tambah Satu Gear
    cy.get('#modalView_single').should('be.visible');
    cy.get('#modalView_single input[name="name"]').type(GEAR_NAME);
    cy.get('#modalView_single select[name="type"]').select('Carrier');
    cy.get('#modalView_single input[name="is_gore_tex"]').check();
    cy.get('#modalView_single textarea[name="notes"]').type('Carrier pendakian 60L kotor lumpur');
    cy.get('#modalView_single button[type="submit"]').click();

    // Verifikasi redirect sukses dan gear baru muncul di daftar Koleksi Gear
    cy.url().should('include', 'success=gear_added');
    cy.get('#statusAlert')
      .should('be.visible')
      .and('contain.text', 'Satu gear baru berhasil ditambahkan ke koleksi Anda!');
    cy.contains('h3', GEAR_NAME).should('be.visible');
  });

  it('TC-OL-004: Customer dapat membuat pesanan laundry baru dan tercatat Pending', () => {
    loginCustomer(CUSTOMER_EMAIL, CUSTOMER_PASS);
    cy.url().should('include', 'dashboard_customer.php');

    // Pastikan minimal ada 1 gear terdaftar, lalu pilih gear pertama yang tersedia
    cy.get('#gearSelect option').should('have.length.greaterThan', 1);
    cy.get('#gearSelect option')
      .eq(1)
      .then(($opt) => {
        const gearId = $opt.val();
        cy.get('#gearSelect').select(gearId);
      });

    // Lengkapi form Buat Pesanan Baru
    cy.get('select[name="pickup_time"]').select('10.00-12.00');
    cy.get('input.condition-cb[value="lumpur"]').check();
    cy.get('textarea[name="pickup_address"]').type('Jl. Raya Tlogomas No. 246, Malang');
    cy.get('textarea[name="delivery_address"]').type('Jl. Raya Tlogomas No. 246, Malang');
    cy.get('select[name="payment_method"]').select('Transfer Bank');
    cy.get('#promoCodeInput').type('OUTDOOR10');

    // Pastikan kalkulasi harga dan label promo tampil sebelum submit
    cy.get('#promoLabel').should('be.visible');
    cy.get('#priceDisplay').should('not.have.text', '0');

    // Kirim pesanan
    cy.get('#bookingForm button[type="submit"]').click();

    // Verifikasi pesanan berhasil tercatat dan berstatus Pending
    cy.url().should('include', 'success=order_created');
    cy.get('#statusAlert')
      .should('be.visible')
      .and('contain.text', 'Aksi berhasil diproses!');
    cy.contains('span', 'Pending').should('be.visible');
  });
});