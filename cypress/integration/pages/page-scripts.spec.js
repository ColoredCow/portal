// Opens pages whose own script needs the main bundle (Vue, jQuery, axios) and
// fails on any browser error. cypress/support/index.js ignores such errors, so
// this spec collects them itself.
const visitAndCollectErrors = (path) => {
  const errors = [];
  cy.visit(path, {
    onBeforeLoad(win) {
      win.addEventListener("error", (event) => errors.push(event.message));
      win.addEventListener("unhandledrejection", (event) => errors.push(String(event.reason)));
    },
  });

  return cy.wrap(errors, { log: false });
};

describe("Page scripts", () => {
  beforeEach(() => {
    cy.login(Cypress.env("users").superadmin);
    cy.get("#navbarDropdown");
  });

  [
    "/invoice/create",
    "/projects/create",
    "/projects/1/edit",
    "/projects/1/show",
    "/client/1/edit/address",
    "/client/1/edit/contact-persons",
    "/hr-new/evaluation/segments",
    "/hr-new/evaluation/segment/1/parameters",
  ].forEach((path) => {
    it(`renders ${path} without script errors`, () => {
      visitAndCollectErrors(path).should("deep.equal", []);
      cy.get("main").should("not.contain", "{{");
    });
  });

  // The amount in words comes from a jQuery handler inside the Vue form, so this
  // also fails if jQuery attaches its handlers before Vue mounts.
  it("updates the total and the amount in words on a new invoice", () => {
    cy.visit("/invoice/create");
    cy.get("#currency").select("INR");
    cy.get("#amount").type("1000");
    cy.contains("Total Amount : 1180");
    cy.get("#container").should("contain", "ONE THOUSAND ONE HUNDRED AND EIGHTY RUPEE");
  });

  it("draws the revenue chart on the finance dashboard", () => {
    // Fixed data, because the real figures need a live exchange rate.
    cy.intercept("GET", "**/get-report-data*", {
      labels: ["Client A", "Client B"],
      data: {
        current_period_total_amount: 300,
        previous_period_total_amount: 150,
        current_period_client_data: [100, 200],
        previous_period_client_data: [50, 100],
      },
    }).as("reportData");

    visitAndCollectErrors("/report/finance/dashboard").should("deep.equal", []);
    cy.wait("@reportData");
    cy.get("#financeReportRevenueTrends").should(([canvas]) => {
      const { data } = canvas.getContext("2d").getImageData(0, 0, canvas.width, canvas.height);
      expect(data.some((value) => value > 0), "chart has drawn pixels").to.equal(true);
    });
  });
});
