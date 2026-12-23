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
    "/report/finance/dashboard",
  ].forEach((path) => {
    it(`renders ${path} without script errors`, () => {
      visitAndCollectErrors(path).should("deep.equal", []);
      cy.get("main").should("not.contain", "{{");
    });
  });

  it("updates the total and the amount in words on a new invoice", () => {
    cy.visit("/invoice/create");
    cy.get("#currency").select("INR");
    cy.get("#amount").type("1000");
    cy.contains("Total Amount : 1180");
    cy.get("#container").should("contain", "ONE THOUSAND ONE HUNDRED EIGHTY RUPEE");
  });

  it("draws the revenue chart on the finance dashboard", () => {
    cy.intercept("**/get-report-data*").as("reportData");
    cy.visit("/report/finance/dashboard");
    cy.wait("@reportData").its("response.statusCode").should("eq", 200);
    cy.get("#financeReportRevenueTrends").invoke("height").should("be.gt", 0);
  });
});
